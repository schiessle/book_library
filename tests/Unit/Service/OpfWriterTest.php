<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Tests\Unit\Service;

use OCA\BookLibrary\Service\BookMetadata;
use OCA\BookLibrary\Service\EpubParser;
use OCA\BookLibrary\Service\OpfWriter;
use PHPUnit\Framework\TestCase;

class OpfWriterTest extends TestCase {
	private OpfWriter $writer;
	private EpubParser $parser;

	protected function setUp(): void {
		parent::setUp();
		$this->writer = new OpfWriter();
		$this->parser = new EpubParser();
	}

	private function metadata(): BookMetadata {
		$meta = new BookMetadata();
		$meta->title = 'Die Blechtrommel & mehr';
		$meta->authors = [
			['name' => 'Günter Grass', 'sortName' => 'Grass, Günter'],
			['name' => 'Second Author', 'sortName' => null],
		];
		$meta->isbn = '9780316080682';
		$meta->language = 'de';
		$meta->publisher = 'Steidl';
		$meta->published = '1959';
		$meta->description = "First line\nSecond line with <angle> brackets";
		return $meta;
	}

	public function testNewFileCanBeReadBack(): void {
		$xml = $this->writer->write(null, $this->metadata());
		$read = $this->parser->parseOpf($xml);

		$this->assertNotNull($read);
		$this->assertSame('Die Blechtrommel & mehr', $read->title);
		$this->assertSame($this->metadata()->authors, $read->authors);
		$this->assertSame('9780316080682', $read->isbn);
		$this->assertSame('de', $read->language);
		$this->assertSame('Steidl', $read->publisher);
		$this->assertSame('1959', $read->published);
		$this->assertStringContainsString('unique-identifier="uuid_id"', $xml);
		$this->assertMatchesRegularExpression('/<dc:identifier id="uuid_id">urn:uuid:[0-9a-f-]{36}<\/dc:identifier>/', $xml);
	}

	public function testFormatsAndLinksCanBeReadBack(): void {
		$meta = $this->metadata();
		$meta->formats = ['paper', 'audio'];
		$meta->links = ['audio' => 'https://www.audible.de/pd/B0123?ref=a&x=1'];

		$xml = $this->writer->write(null, $meta);
		$read = $this->parser->parseOpf($xml);

		$this->assertStringContainsString('<meta name="book_library:formats" content="paper audio"/>', $xml);
		$this->assertSame(['paper', 'audio'], $read?->formats);
		$this->assertSame(['audio' => 'https://www.audible.de/pd/B0123?ref=a&x=1'], $read?->links);

		// written again without them, they are removed
		$meta->formats = null;
		$meta->links = [];
		$rewritten = $this->writer->write($xml, $meta);
		$this->assertStringNotContainsString('book_library:', $rewritten);
		$this->assertNull($this->parser->parseOpf($rewritten)?->formats);
	}

	public function testABookAlwaysHasAFormat(): void {
		$meta = new BookMetadata();
		$this->assertSame(['paper'], $meta->effectiveFormats(false));
		$this->assertSame(['ebook'], $meta->effectiveFormats(true));

		// e.g. a metadata.opf edited by hand
		$meta->formats = [];
		$read = $this->parser->parseOpf($this->writer->write(null, $meta));
		$this->assertSame(['paper'], $read?->effectiveFormats(false));
		$this->assertSame(['ebook'], $read?->effectiveFormats(true));
	}

	public function testUnknownFormatsAndOtherLinksAreIgnored(): void {
		$xml = <<<'XML'
			<?xml version="1.0" encoding="utf-8"?>
			<package xmlns="http://www.idpf.org/2007/opf" version="2.0">
			  <metadata xmlns:dc="http://purl.org/dc/elements/1.1/">
			    <dc:title>Dune</dc:title>
			    <meta name="book_library:formats" content="Audio, vinyl ebook"/>
			    <meta name="book_library:link:audio" content="javascript:alert(1)"/>
			    <meta name="book_library:link:paper" content="https://example.org/"/>
			    <meta name="book_library:link:ebook" content="https://www.kobo.com/ebook/dune"/>
			    <meta name="book_library:link:audio" content="https://www.audible.de/pd/B0123"/>
			  </metadata>
			</package>
			XML;

		$read = $this->parser->parseOpf($xml);

		$this->assertSame(['ebook', 'audio'], $read?->formats);
		$this->assertSame(['audio' => 'https://www.audible.de/pd/B0123'], $read?->links);
	}

	public function testUnknownValuesAreLeftOut(): void {
		$meta = new BookMetadata();
		$meta->title = 'Only a title';

		$xml = $this->writer->write(null, $meta);

		$this->assertStringContainsString('<dc:title>Only a title</dc:title>', $xml);
		$this->assertStringNotContainsString('dc:creator', $xml);
		$this->assertStringNotContainsString('dc:publisher', $xml);
	}

	public function testExistingFileKeepsWhatTheAppDoesNotManage(): void {
		$existing = <<<'XML'
			<?xml version="1.0" encoding="utf-8"?>
			<package xmlns="http://www.idpf.org/2007/opf" unique-identifier="uuid_id" version="2.0">
				<metadata xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:opf="http://www.idpf.org/2007/opf">
					<dc:identifier opf:scheme="calibre" id="calibre_id">42</dc:identifier>
					<dc:identifier opf:scheme="uuid" id="uuid_id">0b4f3c4e-1111-4222-8333-944455556666</dc:identifier>
					<dc:title>Old title</dc:title>
					<dc:creator opf:file-as="Author, Old" opf:role="aut">Old Author</dc:creator>
					<dc:identifier opf:scheme="ISBN">0306406152</dc:identifier>
					<dc:subject>Classics</dc:subject>
					<meta name="calibre:series" content="A series"/>
				</metadata>
				<guide><reference type="cover" title="Cover" href="cover.jpg"/></guide>
			</package>
			XML;
		$meta = new BookMetadata();
		$meta->title = 'New title';
		$meta->isbn = '9780316080682';

		$xml = $this->writer->write($existing, $meta);
		$read = $this->parser->parseOpf($xml);

		$this->assertSame('New title', $read?->title);
		$this->assertSame([], $read->authors, 'the authors were not given, so they are removed');
		$this->assertSame('9780316080682', $read->isbn);
		$this->assertSame(['Classics'], $read->subjects);
		$this->assertStringContainsString('calibre:series', $xml);
		$this->assertStringContainsString('0b4f3c4e-1111-4222-8333-944455556666', $xml);
		$this->assertStringContainsString('<dc:identifier opf:scheme="calibre" id="calibre_id">42</dc:identifier>', $xml);
		$this->assertStringContainsString('<guide>', $xml);
		$this->assertStringNotContainsString('Old title', $xml);
		$this->assertStringNotContainsString('0306406152', $xml);
	}

	public function testUniqueIsbnIdentifierIsReplacedByUuid(): void {
		$existing = <<<'XML'
			<?xml version="1.0"?>
			<package xmlns="http://www.idpf.org/2007/opf" unique-identifier="bookid" version="2.0">
				<metadata xmlns:dc="http://purl.org/dc/elements/1.1/">
					<dc:identifier id="bookid">978-0-316-08068-2</dc:identifier>
					<dc:title>Title</dc:title>
				</metadata>
			</package>
			XML;
		$meta = new BookMetadata();
		$meta->title = 'Title';

		$xml = $this->writer->write($existing, $meta);

		$this->assertNull($this->parser->parseOpf($xml)?->isbn);
		$this->assertMatchesRegularExpression('/<dc:identifier id="bookid">urn:uuid:[0-9a-f-]{36}<\/dc:identifier>/', $xml);
	}
}
