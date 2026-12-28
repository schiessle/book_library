<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Service;

use DOMDocument;
use DOMElement;
use DOMXPath;
use ZipArchive;

/**
 * Extracts metadata and the cover image from an EPUB file (EPUB 2 and 3), and
 * the metadata from a standalone OPF package document like metadata.opf.
 */
class EpubParser {
	private const MAX_COVER_SIZE = 15 * 1024 * 1024;
	private const MAX_OPF_SIZE = 5 * 1024 * 1024;

	/**
	 * @param string $path local path of the epub file
	 * @return BookMetadata|null null if the file is not a readable epub
	 */
	public function parse(string $path): ?BookMetadata {
		$zip = new ZipArchive();
		if ($zip->open($path, ZipArchive::RDONLY) !== true) {
			return null;
		}

		try {
			$opfPath = $this->findOpfPath($zip);
			if ($opfPath === null) {
				return null;
			}
			$opf = $this->readEntry($zip, $opfPath, self::MAX_OPF_SIZE);
			if ($opf === null) {
				return null;
			}

			$dom = $this->loadXml($opf);
			if ($dom === null) {
				return null;
			}
			$xpath = new DOMXPath($dom);
			$meta = $this->readMetadata($xpath);

			$coverHref = $this->findCoverHref($xpath);
			if ($coverHref !== null) {
				$coverPath = $this->resolvePath(dirname($opfPath), $coverHref);
				$meta->cover = $this->readEntry($zip, $coverPath, self::MAX_COVER_SIZE);
			}

			return $meta;
		} finally {
			$zip->close();
		}
	}

	/**
	 * Read the metadata of an OPF package document, e.g. a metadata.opf file
	 * next to a book. The cover is not read.
	 *
	 * @return BookMetadata|null null if it is no readable XML
	 */
	public function parseOpf(string $xml): ?BookMetadata {
		if (strlen($xml) > self::MAX_OPF_SIZE) {
			return null;
		}
		$dom = $this->loadXml($xml);
		return $dom === null ? null : $this->readMetadata(new DOMXPath($dom));
	}

	private function readMetadata(DOMXPath $xpath): BookMetadata {
		$meta = new BookMetadata();
		$meta->title = $this->firstValue($xpath, 'title');
		$meta->authors = $this->authors($xpath);
		$meta->isbn = $this->isbn($xpath);
		$meta->language = $this->firstValue($xpath, 'language');
		$meta->publisher = $this->firstValue($xpath, 'publisher');
		$meta->published = $this->firstValue($xpath, 'date');
		$description = $this->firstValue($xpath, 'description');
		if ($description !== null) {
			// descriptions often contain HTML markup
			$description = trim(html_entity_decode(strip_tags($description), ENT_QUOTES | ENT_HTML5));
		}
		$meta->description = $description !== '' ? $description : null;
		$meta->subjects = $this->allValues($xpath, 'subject');
		$this->readFormats($xpath, $meta);
		return $meta;
	}

	/**
	 * The formats and links the app writes to metadata.opf, see OpfWriter
	 */
	private function readFormats(DOMXPath $xpath, BookMetadata $meta): void {
		foreach ($xpath->query("//*[local-name()='metadata']/*[local-name()='meta'][starts-with(@name, '" . OpfWriter::META_PREFIX . "')]") ?: [] as $node) {
			if (!$node instanceof DOMElement) {
				continue;
			}
			$name = substr($node->getAttribute('name'), strlen(OpfWriter::META_PREFIX));
			$content = trim($node->getAttribute('content'));
			if ($name === 'formats') {
				$formats = preg_split('/[\s,]+/', strtolower($content), -1, PREG_SPLIT_NO_EMPTY) ?: [];
				$meta->formats = array_values(array_intersect(BookMetadata::FORMATS, $formats));
			} elseif (str_starts_with($name, 'link:')) {
				$format = substr($name, strlen('link:'));
				if (in_array($format, BookMetadata::LINK_FORMATS, true) && self::isWebLink($content)) {
					$meta->links[$format] ??= $content;
				}
			}
		}
	}

	/**
	 * Only http and https links, as they are opened from the app
	 */
	public static function isWebLink(string $url): bool {
		return preg_match('#^https?://[^\s/?\#]+#i', $url) === 1 && filter_var($url, FILTER_VALIDATE_URL) !== false;
	}

	/**
	 * The first identifier which is a valid ISBN, either marked as ISBN
	 * (opf:scheme="ISBN", "urn:isbn:...") or just looking like one
	 */
	private function isbn(DOMXPath $xpath): ?string {
		foreach ($this->metadataNodes($xpath, 'identifier') as $node) {
			$isbn = Isbn::normalize($node->textContent);
			if ($isbn !== null) {
				return $isbn;
			}
		}
		return null;
	}

	private function findOpfPath(ZipArchive $zip): ?string {
		$container = $this->readEntry($zip, 'META-INF/container.xml', 1024 * 1024);
		if ($container !== null) {
			$dom = $this->loadXml($container);
			if ($dom !== null) {
				$xpath = new DOMXPath($dom);
				$nodes = $xpath->query("//*[local-name()='rootfile']/@full-path");
				if ($nodes !== false && $nodes->length > 0) {
					return $nodes->item(0)->nodeValue;
				}
			}
		}
		// broken container.xml, look for any opf file
		for ($i = 0; $i < $zip->numFiles; $i++) {
			$name = $zip->getNameIndex($i);
			if ($name !== false && str_ends_with(strtolower($name), '.opf')) {
				return $name;
			}
		}
		return null;
	}

	/**
	 * Many epubs in the wild contain slightly broken XML, e.g. unescaped
	 * ampersands, so we try a bit harder before giving up.
	 */
	private function loadXml(string $xml): ?DOMDocument {
		$previous = libxml_use_internal_errors(true);
		try {
			// The last attempt uses libxml's recovery mode. It is enabled with
			// the property because LIBXML_RECOVER only exists since PHP 8.4.
			$attempts = [
				[$xml, false],
				[preg_replace('/&(?!#?[a-zA-Z0-9]+;)/', '&amp;', $xml) ?? $xml, false],
				[$xml, true],
			];
			foreach ($attempts as [$content, $recover]) {
				$dom = new DOMDocument();
				$dom->recover = $recover;
				if ($dom->loadXML($content, LIBXML_NONET)) {
					return $dom;
				}
			}
			return null;
		} finally {
			libxml_clear_errors();
			libxml_use_internal_errors($previous);
		}
	}

	private function readEntry(ZipArchive $zip, string $name, int $maxSize): ?string {
		$stat = $zip->statName($name, ZipArchive::FL_NOCASE);
		if ($stat === false || $stat['size'] > $maxSize) {
			return null;
		}
		// the size in the zip header can be forged, so never read more than allowed
		$data = $zip->getFromIndex($stat['index'], $maxSize + 1);
		return $data === false || strlen($data) > $maxSize ? null : $data;
	}

	private function metadataNodes(DOMXPath $xpath, string $element): array {
		$nodes = $xpath->query("//*[local-name()='metadata']//*[local-name()='$element']");
		return $nodes === false ? [] : iterator_to_array($nodes);
	}

	private function firstValue(DOMXPath $xpath, string $element): ?string {
		foreach ($this->metadataNodes($xpath, $element) as $node) {
			$value = $this->clean($node->textContent);
			if ($value !== null) {
				return $value;
			}
		}
		return null;
	}

	/**
	 * @return string[]
	 */
	private function allValues(DOMXPath $xpath, string $element): array {
		$values = [];
		foreach ($this->metadataNodes($xpath, $element) as $node) {
			$value = $this->clean($node->textContent);
			if ($value !== null) {
				$values[] = $value;
			}
		}
		return array_values(array_unique($values));
	}

	/**
	 * Creators with an explicit role other than "aut" (e.g. editors,
	 * illustrators) are skipped, unless there are no authors at all.
	 *
	 * @return list<array{name: string, sortName: ?string}>
	 */
	private function authors(DOMXPath $xpath): array {
		$authors = [];
		$others = [];
		foreach ($this->metadataNodes($xpath, 'creator') as $node) {
			/** @var DOMElement $node */
			$name = $this->clean($node->textContent);
			if ($name === null) {
				continue;
			}
			$author = ['name' => $name, 'sortName' => $this->creatorFileAs($xpath, $node)];
			$role = $this->creatorRole($xpath, $node);
			if ($role === null || $role === 'aut') {
				$authors[$name] ??= $author;
			} else {
				$others[$name] ??= $author;
			}
		}
		return array_values($authors ?: $others);
	}

	/**
	 * The sort form of a name, e.g. "Rowling, J. K."
	 */
	private function creatorFileAs(DOMXPath $xpath, DOMElement $node): ?string {
		// EPUB 2: opf:file-as attribute
		foreach ($node->attributes as $attribute) {
			if ($attribute->localName === 'file-as') {
				return $this->clean($attribute->value);
			}
		}
		// EPUB 3: <meta refines="#id" property="file-as">Rowling, J. K.</meta>
		$id = $node->getAttribute('id');
		if ($id !== '') {
			$fileAs = $this->firstElementText($xpath, "//*[local-name()='meta'][@refines='#$id'][@property='file-as']");
			if ($fileAs !== null) {
				return $this->clean($fileAs);
			}
		}
		return null;
	}

	private function creatorRole(DOMXPath $xpath, DOMElement $node): ?string {
		// EPUB 2: opf:role attribute
		foreach ($node->attributes as $attribute) {
			if ($attribute->localName === 'role') {
				return strtolower(trim($attribute->value));
			}
		}
		// EPUB 3: <meta refines="#id" property="role">aut</meta>
		$id = $node->getAttribute('id');
		if ($id !== '') {
			$role = $this->firstElementText($xpath, "//*[local-name()='meta'][@refines='#$id'][@property='role']");
			if ($role !== null) {
				return strtolower(trim($role));
			}
		}
		return null;
	}

	private function firstElementText(DOMXPath $xpath, string $query): ?string {
		$nodes = $xpath->query($query);
		$node = $nodes === false ? null : $nodes->item(0);
		return $node instanceof DOMElement ? $node->textContent : null;
	}

	private function findCoverHref(DOMXPath $xpath): ?string {
		$items = $xpath->query("//*[local-name()='manifest']/*[local-name()='item']");
		if ($items === false) {
			return null;
		}

		$byId = [];
		$images = [];
		foreach ($items as $item) {
			/** @var DOMElement $item */
			$href = $item->getAttribute('href');
			$mediaType = $item->getAttribute('media-type');
			$byId[$item->getAttribute('id')] = $item;
			if (!str_starts_with($mediaType, 'image/')) {
				continue;
			}
			// EPUB 3
			if (in_array('cover-image', explode(' ', $item->getAttribute('properties')), true)) {
				return $href;
			}
			$images[] = $item;
		}

		// EPUB 2: <meta name="cover" content="item-id"/>
		$meta = $xpath->query("//*[local-name()='metadata']/*[local-name()='meta'][@name='cover']/@content");
		if ($meta !== false && $meta->length > 0) {
			$id = $meta->item(0)->nodeValue;
			if (isset($byId[$id]) && str_starts_with($byId[$id]->getAttribute('media-type'), 'image/')) {
				return $byId[$id]->getAttribute('href');
			}
		}

		// guess by name
		foreach ($images as $item) {
			if (stripos($item->getAttribute('id') . ' ' . $item->getAttribute('href'), 'cover') !== false) {
				return $item->getAttribute('href');
			}
		}
		return null;
	}

	private function resolvePath(string $base, string $href): string {
		$href = rawurldecode(explode('#', $href)[0]);
		$path = ($base === '.' || $base === '') ? $href : $base . '/' . $href;
		$parts = [];
		foreach (explode('/', $path) as $part) {
			if ($part === '' || $part === '.') {
				continue;
			}
			if ($part === '..') {
				array_pop($parts);
				continue;
			}
			$parts[] = $part;
		}
		return implode('/', $parts);
	}

	private function clean(string $value): ?string {
		$value = trim(preg_replace('/\s+/u', ' ', $value) ?? '');
		return $value === '' ? null : $value;
	}
}
