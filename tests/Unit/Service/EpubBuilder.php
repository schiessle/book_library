<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\EbookLibrary\Tests\Unit\Service;

/**
 * Writes small EPUB files for the tests
 */
class EpubBuilder {
	public const CONTAINER = <<<'XML'
		<?xml version="1.0" encoding="UTF-8"?>
		<container version="1.0" xmlns="urn:oasis:names:tc:opendocument:xmlns:container">
			<rootfiles>
				<rootfile full-path="OEBPS/content.opf" media-type="application/oebps-package+xml"/>
			</rootfiles>
		</container>
		XML;

	/** @var list<string> */
	private array $files = [];

	/**
	 * @param array<string, string> $entries file name => content
	 * @return string path of the epub
	 */
	public function build(array $entries): string {
		$path = tempnam(sys_get_temp_dir(), 'epub-test-');
		$this->files[] = $path;
		$zip = new \ZipArchive();
		$zip->open($path, \ZipArchive::OVERWRITE);
		$zip->addFromString('mimetype', 'application/epub+zip');
		foreach ($entries as $name => $content) {
			$zip->addFromString($name, $content);
		}
		$zip->close();
		return $path;
	}

	/**
	 * An epub with the default container.xml and the given package document
	 */
	public function withOpf(string $opf, array $more = []): string {
		return $this->build(['META-INF/container.xml' => self::CONTAINER, 'OEBPS/content.opf' => $opf] + $more);
	}

	/**
	 * A small valid PNG image
	 */
	public static function png(int $width = 20, int $height = 30): string {
		$image = imagecreatetruecolor($width, $height);
		imagefill($image, 0, 0, imagecolorallocate($image, 200, 40, 40));
		ob_start();
		imagepng($image);
		return (string)ob_get_clean();
	}

	public function cleanUp(): void {
		foreach ($this->files as $file) {
			@unlink($file);
		}
		$this->files = [];
	}
}
