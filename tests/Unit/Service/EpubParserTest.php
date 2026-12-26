<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Tests\Unit\Service;

use OCA\BookLibrary\Service\EpubParser;
use PHPUnit\Framework\TestCase;

class EpubParserTest extends TestCase {
	private EpubParser $parser;
	private EpubBuilder $epubs;

	protected function setUp(): void {
		parent::setUp();
		$this->parser = new EpubParser();
		$this->epubs = new EpubBuilder();
	}

	protected function tearDown(): void {
		$this->epubs->cleanUp();
		parent::tearDown();
	}

	public function testEpub3Metadata(): void {
		$opf = <<<'XML'
			<?xml version="1.0" encoding="UTF-8"?>
			<package xmlns="http://www.idpf.org/2007/opf" version="3.0" unique-identifier="id">
				<metadata xmlns:dc="http://purl.org/dc/elements/1.1/">
					<dc:identifier id="id">urn:uuid:9f2b1c3e-0000-4000-8000-000000000001</dc:identifier>
					<dc:identifier>urn:isbn:978-0-316-08068-2</dc:identifier>
					<dc:title>  The   Dragon Path </dc:title>
					<dc:creator id="a1">Daniel Abraham</dc:creator>
					<meta refines="#a1" property="file-as">Abraham, Daniel</meta>
					<meta refines="#a1" property="role">aut</meta>
					<dc:creator id="e1">Some Editor</dc:creator>
					<meta refines="#e1" property="role">edt</meta>
					<dc:language>en-US</dc:language>
					<dc:publisher>Orbit</dc:publisher>
					<dc:date>2011-04-07</dc:date>
					<dc:description>&lt;p&gt;Wars &amp;amp; &lt;b&gt;dragons&lt;/b&gt;&lt;/p&gt;</dc:description>
					<dc:subject>Fantasy</dc:subject>
					<dc:subject>Fantasy</dc:subject>
				</metadata>
				<manifest>
					<item id="cover" href="images/cover.png" media-type="image/png" properties="cover-image"/>
				</manifest>
			</package>
			XML;
		$meta = $this->parser->parse($this->epubs->withOpf($opf, ['OEBPS/images/cover.png' => EpubBuilder::png()]));

		$this->assertNotNull($meta);
		$this->assertSame('The Dragon Path', $meta->title);
		// the editor is skipped as there is an author
		$this->assertSame([['name' => 'Daniel Abraham', 'sortName' => 'Abraham, Daniel']], $meta->authors);
		$this->assertSame('9780316080682', $meta->isbn);
		$this->assertSame('en-US', $meta->language);
		$this->assertSame('Orbit', $meta->publisher);
		$this->assertSame('2011-04-07', $meta->published);
		$this->assertSame('Wars & dragons', $meta->description);
		$this->assertSame(['Fantasy'], $meta->subjects);
		$this->assertSame(EpubBuilder::png(), $meta->cover);
	}

	public function testEpub2CoverAndFileAs(): void {
		$opf = <<<'XML'
			<?xml version="1.0" encoding="UTF-8"?>
			<package xmlns="http://www.idpf.org/2007/opf" xmlns:opf="http://www.idpf.org/2007/opf" version="2.0">
				<metadata xmlns:dc="http://purl.org/dc/elements/1.1/">
					<dc:title>Old Style</dc:title>
					<dc:creator opf:role="aut" opf:file-as="Writer, Ann">Ann Writer</dc:creator>
					<meta name="cover" content="cover-img"/>
				</metadata>
				<manifest>
					<item id="cover-img" href="../Images/c.png" media-type="image/png"/>
				</manifest>
			</package>
			XML;
		// the href points to the parent folder of the package document
		$meta = $this->parser->parse($this->epubs->withOpf($opf, ['Images/c.png' => EpubBuilder::png()]));

		$this->assertNotNull($meta);
		$this->assertSame([['name' => 'Ann Writer', 'sortName' => 'Writer, Ann']], $meta->authors);
		$this->assertSame(EpubBuilder::png(), $meta->cover);
	}

	public function testOtherCreatorsAreUsedWithoutAuthors(): void {
		$opf = <<<'XML'
			<?xml version="1.0"?>
			<package xmlns="http://www.idpf.org/2007/opf" xmlns:opf="http://www.idpf.org/2007/opf" version="2.0">
				<metadata xmlns:dc="http://purl.org/dc/elements/1.1/">
					<dc:title>Anthology</dc:title>
					<dc:creator opf:role="edt">Ed Itor</dc:creator>
				</metadata>
			</package>
			XML;
		$meta = $this->parser->parse($this->epubs->withOpf($opf));

		$this->assertSame([['name' => 'Ed Itor', 'sortName' => null]], $meta?->authors);
	}

	public function testBrokenXmlIsRepaired(): void {
		// unescaped ampersand, a common error in the wild
		$opf = '<?xml version="1.0"?><package xmlns="http://www.idpf.org/2007/opf"><metadata xmlns:dc="http://purl.org/dc/elements/1.1/">'
			. '<dc:title>Stars & Sky</dc:title></metadata></package>';
		$meta = $this->parser->parse($this->epubs->withOpf($opf));

		$this->assertSame('Stars & Sky', $meta?->title);
	}

	public function testPackageDocumentIsFoundWithoutContainer(): void {
		$opf = '<?xml version="1.0"?><package xmlns="http://www.idpf.org/2007/opf"><metadata xmlns:dc="http://purl.org/dc/elements/1.1/">'
			. '<dc:title>No container</dc:title></metadata></package>';
		$meta = $this->parser->parse($this->epubs->build(['book/content.opf' => $opf]));

		$this->assertSame('No container', $meta?->title);
	}

	public function testExternalEntitiesAreNotLoaded(): void {
		$secret = tempnam(sys_get_temp_dir(), 'secret-');
		file_put_contents($secret, 'top secret');
		$opf = '<?xml version="1.0"?><!DOCTYPE package [<!ENTITY xxe SYSTEM "file://' . $secret . '">]>'
			. '<package xmlns="http://www.idpf.org/2007/opf"><metadata xmlns:dc="http://purl.org/dc/elements/1.1/">'
			. '<dc:title>Title &xxe;</dc:title></metadata></package>';
		try {
			$meta = $this->parser->parse($this->epubs->withOpf($opf));
		} finally {
			unlink($secret);
		}

		$this->assertStringNotContainsString('top secret', (string)$meta?->title);
	}

	public function testInvalidFiles(): void {
		$notAZip = tempnam(sys_get_temp_dir(), 'epub-test-');
		file_put_contents($notAZip, 'this is no epub');
		try {
			$this->assertNull($this->parser->parse($notAZip));
		} finally {
			unlink($notAZip);
		}
		$this->assertNull($this->parser->parse($this->epubs->build(['chapter.xhtml' => '<html/>'])));
		$this->assertNull($this->parser->parse('/does/not/exist.epub'));
	}
}
