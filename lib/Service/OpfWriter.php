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

/**
 * Writes the metadata of a book to a metadata.opf file (OPF 2.0, as written
 * by Calibre). If the file exists, only the fields the app manages are
 * replaced, everything else in it is kept. The formats and links of the
 * book are stored as <meta name="book_library:..."> elements.
 */
class OpfWriter {
	private const OPF_NS = 'http://www.idpf.org/2007/opf';
	private const DC_NS = 'http://purl.org/dc/elements/1.1/';
	/** Dublin Core elements written from the metadata, see BookMetadata::EDITABLE */
	private const MANAGED = ['title', 'creator', 'language', 'publisher', 'date', 'description'];
	/** prefix of the <meta name="..."> elements of the app: formats and links */
	public const META_PREFIX = 'book_library:';

	/**
	 * @param string|null $existing content of the existing file, if any
	 */
	public function write(?string $existing, BookMetadata $meta): string {
		$dom = $existing !== null ? $this->load($existing) : null;
		$dom ??= $this->skeleton();
		$xpath = new DOMXPath($dom);
		$metadata = $this->metadataElement($dom, $xpath);
		$isbnId = $this->removeManaged($xpath, $metadata);

		$add = function (string $name, string $value, array $attributes = []) use ($dom, $metadata): DOMElement {
			$element = $dom->createElementNS(self::DC_NS, 'dc:' . $name);
			$element->appendChild($dom->createTextNode($value));
			// attached first, so the attributes use the prefix declared in the document
			$metadata->appendChild($element);
			foreach ($attributes as $attribute => $attributeValue) {
				$element->setAttributeNS(self::OPF_NS, 'opf:' . $attribute, $attributeValue);
			}
			return $element;
		};

		if ($meta->title !== null) {
			$add('title', $meta->title);
		}
		foreach ($meta->authors as $author) {
			$attributes = ['role' => 'aut'];
			if ($author['sortName'] !== null) {
				$attributes['file-as'] = $author['sortName'];
			}
			$add('creator', $author['name'], $attributes);
		}
		if ($meta->isbn !== null) {
			$add('identifier', $meta->isbn, ['scheme' => 'ISBN'])->setAttribute('id', $isbnId ?? 'isbn');
		} elseif ($isbnId !== null && $this->isUniqueIdentifier($dom, $isbnId)) {
			// the package needs the identifier it names as unique identifier
			$add('identifier', 'urn:uuid:' . $this->uuid())->setAttribute('id', $isbnId);
		}
		foreach (['language' => 'language', 'publisher' => 'publisher', 'published' => 'date', 'description' => 'description'] as $field => $element) {
			if ($meta->$field !== null) {
				$add($element, $meta->$field);
			}
		}

		if ($meta->formats !== null) {
			$this->addMeta($dom, $metadata, 'formats', implode(' ', $meta->formats));
		}
		foreach (BookMetadata::LINK_FORMATS as $format) {
			if (isset($meta->links[$format])) {
				$this->addMeta($dom, $metadata, 'link:' . $format, $meta->links[$format]);
			}
		}

		$dom->formatOutput = true;
		$xml = $dom->saveXML();
		if ($xml === false) {
			throw new \RuntimeException('Could not write metadata.opf');
		}
		return $xml;
	}

	/**
	 * An OPF 2 <meta name="..." content="...">, as Calibre writes its own
	 */
	private function addMeta(DOMDocument $dom, DOMElement $metadata, string $name, string $content): void {
		$element = $dom->createElementNS(self::OPF_NS, $this->opfPrefix($metadata) . 'meta');
		$element->setAttribute('name', self::META_PREFIX . $name);
		$element->setAttribute('content', $content);
		$metadata->appendChild($element);
	}

	/**
	 * The prefix of the OPF namespace in <metadata>: Calibre writes the
	 * default namespace, others an "opf:" prefix
	 */
	private function opfPrefix(DOMElement $metadata): string {
		$prefix = $metadata->prefix;
		return $prefix === '' ? '' : $prefix . ':';
	}

	private function load(string $xml): ?DOMDocument {
		$previous = libxml_use_internal_errors(true);
		try {
			$dom = new DOMDocument();
			$dom->preserveWhiteSpace = false;
			if (!$dom->loadXML($xml, LIBXML_NONET) || $dom->documentElement?->localName !== 'package') {
				return null;
			}
			return $dom;
		} finally {
			libxml_clear_errors();
			libxml_use_internal_errors($previous);
		}
	}

	private function skeleton(): DOMDocument {
		$dom = new DOMDocument('1.0', 'UTF-8');
		$package = $dom->createElementNS(self::OPF_NS, 'package');
		$package->setAttribute('version', '2.0');
		$package->setAttribute('unique-identifier', 'uuid_id');
		// declared on the root, so <metadata> keeps the default namespace
		$package->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:opf', self::OPF_NS);
		$dom->appendChild($package);
		$metadata = $dom->createElementNS(self::OPF_NS, 'metadata');
		$metadata->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:dc', self::DC_NS);
		$package->appendChild($metadata);
		$identifier = $dom->createElementNS(self::DC_NS, 'dc:identifier', 'urn:uuid:' . $this->uuid());
		$identifier->setAttribute('id', 'uuid_id');
		$metadata->appendChild($identifier);
		return $dom;
	}

	private function metadataElement(DOMDocument $dom, DOMXPath $xpath): DOMElement {
		$nodes = $xpath->query("/*[local-name()='package']/*[local-name()='metadata']");
		$metadata = $nodes === false ? null : $nodes->item(0);
		if ($metadata instanceof DOMElement) {
			return $metadata;
		}
		$metadata = $dom->createElementNS(self::OPF_NS, 'metadata');
		$root = $dom->documentElement ?? throw new \LogicException('The document has no root element');
		$root->insertBefore($metadata, $root->firstChild);
		return $metadata;
	}

	/**
	 * Remove the managed elements, their EPUB 3 refinements and ISBN identifiers
	 *
	 * @return string|null the id of the removed ISBN identifier, to reuse it
	 */
	private function removeManaged(DOMXPath $xpath, DOMElement $metadata): ?string {
		$isbnId = null;
		$removedIds = [];
		foreach (iterator_to_array($metadata->childNodes) as $node) {
			if (!$node instanceof DOMElement || $node->namespaceURI !== self::DC_NS) {
				continue;
			}
			$isIsbn = $node->localName === 'identifier' && Isbn::normalize($node->textContent) !== null;
			if (!$isIsbn && !in_array($node->localName, self::MANAGED, true)) {
				continue;
			}
			$id = $node->getAttribute('id');
			if ($id !== '') {
				$removedIds[] = $id;
				if ($isIsbn) {
					$isbnId ??= $id;
				}
			}
			$metadata->removeChild($node);
		}
		foreach (iterator_to_array($metadata->childNodes) as $node) {
			if ($node instanceof DOMElement && $node->localName === 'meta'
				&& str_starts_with($node->getAttribute('name'), self::META_PREFIX)) {
				$metadata->removeChild($node);
			}
		}
		foreach ($removedIds as $id) {
			$refines = $xpath->query("//*[local-name()='meta'][@refines='#" . str_replace("'", '', $id) . "']");
			foreach ($refines === false ? [] : iterator_to_array($refines) as $meta) {
				$meta->parentNode?->removeChild($meta);
			}
		}
		return $isbnId;
	}

	private function isUniqueIdentifier(DOMDocument $dom, string $id): bool {
		return $dom->documentElement?->getAttribute('unique-identifier') === $id;
	}

	private function uuid(): string {
		$bytes = random_bytes(16);
		$bytes[6] = chr(ord($bytes[6]) & 0x0f | 0x40);
		$bytes[8] = chr(ord($bytes[8]) & 0x3f | 0x80);
		return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
	}
}
