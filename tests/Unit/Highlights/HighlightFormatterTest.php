<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Tests\Unit\Highlights;

use OCA\BookLibrary\Highlights\Highlight;
use OCA\BookLibrary\Highlights\HighlightFormatter;
use PHPUnit\Framework\TestCase;

class HighlightFormatterTest extends TestCase {
	private HighlightFormatter $formatter;

	protected function setUp(): void {
		parent::setUp();
		$this->formatter = new HighlightFormatter();
	}

	public function testPassagesAreQuotesFollowedByTheNote(): void {
		$markdown = $this->formatter->format([
			new Highlight('1', "It is a truth universally acknowledged,\r\nthat a single man …"),
			new Highlight('2', 'Mr. Darcy', 'First appearance'),
			new Highlight('3', '', 'A note without passage'),
		], 'Note:');

		$this->assertSame(
			"> It is a truth universally acknowledged,\n> that a single man …\n\n"
			. "> Mr. Darcy\n\n**Note:** First appearance\n\n"
			. '**Note:** A note without passage',
			$markdown,
		);
	}

	public function testMarkdownInThePassageIsEscaped(): void {
		$markdown = $this->formatter->format([
			new Highlight('1', "# not a heading\n- not a list\n1984. not a list\n*not bold* <b>not html</b>"),
		], 'Note:');

		$this->assertSame(
			"> \\# not a heading\n> \\- not a list\n> 1984\\. not a list\n> \\*not bold\\* \\<b\\>not html\\</b\\>",
			$markdown,
		);
	}

	public function testEmptyLinesAndControlCharactersAreCleanedUp(): void {
		$markdown = $this->formatter->format([
			new Highlight('1', "\n\nFirst\x07 paragraph\n\n\n\nSecond paragraph\n"),
			new Highlight('2', '   '),
		], 'Note:');

		$this->assertSame("> First paragraph\n>\n> Second paragraph", $markdown);
	}

	public function testSortedByThePositionInTheBook(): void {
		$sorted = $this->formatter->sort([
			new Highlight('c', 'c', cfi: 'epubcfi(/6/14!/4/2/1:0)', createdAt: 1),
			new Highlight('a', 'a', cfi: 'epubcfi(/6/4!/4/2/1:30)', createdAt: 3),
			new Highlight('b', 'b', cfi: 'epubcfi(/6/4!/4/10/1:0)', createdAt: 2),
		]);

		$this->assertSame(['a', 'b', 'c'], array_map(fn (Highlight $highlight) => $highlight->id, $sorted));
	}

	public function testSortedByTimeIfAPositionIsMissing(): void {
		$sorted = $this->formatter->sort([
			new Highlight('c', 'c', cfi: 'epubcfi(/6/4!/4/2/1:0)', createdAt: 30),
			new Highlight('a', 'a', createdAt: 10),
			new Highlight('b', 'b', cfi: 'epubcfi(/6/2!/4/2/1:0)', createdAt: 20),
		]);

		$this->assertSame(['a', 'b', 'c'], array_map(fn (Highlight $highlight) => $highlight->id, $sorted));
	}

	public function testFingerprintIgnoresCaseSpacesAndPunctuation(): void {
		$this->assertSame(
			HighlightFormatter::fingerprint("> It is a truth, universally\n> acknowledged"),
			HighlightFormatter::fingerprint('it is a TRUTH universally acknowledged'),
		);
	}
}
