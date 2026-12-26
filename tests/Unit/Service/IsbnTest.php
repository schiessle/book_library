<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Tests\Unit\Service;

use OCA\BookLibrary\Service\Isbn;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class IsbnTest extends TestCase {
	public static function isbns(): array {
		return [
			'ISBN-13' => ['9780316080682', '9780316080682'],
			'with hyphens' => ['978-0-316-08068-2', '9780316080682'],
			'with spaces and prefix' => ['ISBN 978 0 316 08068 2', '9780316080682'],
			'urn' => ['urn:isbn:978-0-316-08068-2', '9780316080682'],
			'ISBN-10' => ['0-306-40615-2', '0306406152'],
			'ISBN-10 with X' => ['0-8044-2957-x', '080442957X'],
			'wrong check digit' => ['978-0-316-08068-3', null],
			'wrong ISBN-10 check digit' => ['0-306-40615-3', null],
			'too short' => ['978031608068', null],
			'no 978 or 979 prefix' => ['1234567890128', null],
			'uuid' => ['urn:uuid:9f2b1c3e-0000-4000-8000-000000000001', null],
			'text' => ['not an isbn', null],
		];
	}

	#[DataProvider('isbns')]
	public function testNormalize(string $value, ?string $expected): void {
		$this->assertSame($expected, Isbn::normalize($value));
	}
}
