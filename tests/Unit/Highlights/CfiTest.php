<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Tests\Unit\Highlights;

use OCA\BookLibrary\Highlights\Cfi;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CfiTest extends TestCase {
	public static function cfis(): array {
		return [
			'PocketBook' => ['#epubcfi(/6/4[from_conflict-epub]!/4[from_conflict-epub]/2[u7qZ8]/18/2/1:2)', [6, 4, 4, 2, 18, 2, 1, 2]],
			'without hash' => ['epubcfi(/6/14!/4/2/1:0)', [6, 14, 4, 2, 1, 0]],
			'with prefix' => ['pbr:/external##epubcfi(/6/40!/4/2[ch-12]/6/3:47)', [6, 40, 4, 2, 6, 3, 47]],
			'range' => ['epubcfi(/6/4!/4/2,/1:5,/3:9)', [6, 4, 4, 2, 1, 5]],
			'assertion with special characters' => ['epubcfi(/6/4[a/b!c:1]!/4:3)', [6, 4, 4, 3]],
			'no cfi' => ['page 12', null],
			'empty' => ['epubcfi()', null],
		];
	}

	#[DataProvider('cfis')]
	public function testParse(string $cfi, ?array $expected): void {
		$this->assertSame($expected, Cfi::parse($cfi));
	}

	public function testStepsAreComparedAsNumbers(): void {
		$this->assertSame(-1, Cfi::compare([6, 4, 2], [6, 14, 2]));
		$this->assertSame(1, Cfi::compare([6, 14, 2, 1, 22], [6, 14, 2, 1, 3]));
		$this->assertSame(0, Cfi::compare([6, 4], [6, 4]));
		// the position inside an element comes after the element
		$this->assertSame(-1, Cfi::compare([6, 4], [6, 4, 2]));
	}
}
