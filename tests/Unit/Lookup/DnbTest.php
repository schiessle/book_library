<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Tests\Unit\Lookup;

use OCA\BookLibrary\Lookup\Dnb;
use OCA\BookLibrary\Lookup\HttpFetcher;
use PHPUnit\Framework\TestCase;

class DnbTest extends TestCase {
	private const RESPONSE = <<<'XML'
		<?xml version="1.0" encoding="UTF-8"?>
		<searchRetrieveResponse xmlns="http://www.loc.gov/zing/srw/"><numberOfRecords>2</numberOfRecords><records>
		<record><recordData><record xmlns="http://www.loc.gov/MARC21/slim" type="Bibliographic">
			<controlfield tag="001">975512501</controlfield>
			<datafield tag="020" ind1=" " ind2=" "><subfield code="a">3596164532</subfield></datafield>
			<datafield tag="020" ind1=" " ind2=" "><subfield code="a">9783596164530</subfield><subfield code="9">978-3-596-16453-0</subfield></datafield>
			<datafield tag="041" ind1=" " ind2=" "><subfield code="a">ger</subfield></datafield>
			<datafield tag="100" ind1="1" ind2=" "><subfield code="a">Schätzing, Frank</subfield><subfield code="4">aut</subfield></datafield>
			<datafield tag="245" ind1="1" ind2="0"><subfield code="a">Der Schwarm :</subfield><subfield code="b">Roman</subfield></datafield>
			<datafield tag="264" ind1=" " ind2="1"><subfield code="a">Frankfurt am Main</subfield><subfield code="b">Fischer-Taschenbuch-Verl.</subfield><subfield code="c">[2005]</subfield></datafield>
			<datafield tag="700" ind1="1" ind2=" "><subfield code="a">Some, Translator</subfield><subfield code="4">trl</subfield></datafield>
		</record></recordData></record>
		<record><recordData><record xmlns="http://www.loc.gov/MARC21/slim" type="Bibliographic">
			<controlfield tag="001">1</controlfield>
			<datafield tag="100" ind1="1" ind2=" "><subfield code="a">Without Title</subfield></datafield>
		</record></recordData></record>
		</records></searchRetrieveResponse>
		XML;

	public function testRecordsAreParsed(): void {
		$dnb = new Dnb($this->createMock(HttpFetcher::class));

		$candidates = $dnb->parse(self::RESPONSE);

		$this->assertCount(1, $candidates, 'records without title are skipped');
		$book = $candidates[0];
		$this->assertSame('Der Schwarm', $book->title, 'without punctuation and the non-sorting markers');
		$this->assertSame(['Frank Schätzing'], $book->authors, 'only authors, not translators');
		$this->assertSame('9783596164530', $book->isbn, 'the ISBN-13 wins');
		$this->assertSame('Fischer-Taschenbuch-Verl.', $book->publisher);
		$this->assertSame('2005', $book->published);
		$this->assertSame('de', $book->language);
		$this->assertSame('dnb:9783596164530', $book->cover);
		$this->assertSame('https://d-nb.info/975512501', $book->link);
	}

	public function testEveryWordHasToBeInTitleOrName(): void {
		$dnb = new Dnb($this->createMock(HttpFetcher::class));

		$this->assertSame('(tit="Der" or per="Der") and (tit="Schwarm" or per="Schwarm")', $dnb->textQuery('Der "Schwarm"'));
		$this->assertSame('(tit="a" or per="a") and (tit="or" or per="or")', $dnb->textQuery('a) or (=*'), 'CQL syntax is removed');
		$this->assertNull($dnb->textQuery(' ()" '));
	}

	public function testCoverUrlNeedsAValidIsbn(): void {
		$dnb = new Dnb($this->createMock(HttpFetcher::class));

		$this->assertSame('https://portal.dnb.de/opac/mvb/cover?isbn=9783596164530', $dnb->coverUrl('9783596164530'));
		$this->assertNull($dnb->coverUrl('../../etc/passwd'));
	}
}
