<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Tests\Unit\Lookup;

use OCA\BookLibrary\Lookup\HttpFetcher;
use OCA\BookLibrary\Lookup\OpenLibrary;
use PHPUnit\Framework\TestCase;

class OpenLibraryTest extends TestCase {
	public function testIsbnSearchReturnsTheEdition(): void {
		$http = $this->createMock(HttpFetcher::class);
		$http->expects($this->once())->method('json')
			->with($this->stringContains('bibkeys=ISBN%3A9783596164530'))
			->willReturn(['ISBN:9783596164530' => [
				'title' => 'Der Schwarm',
				'authors' => [['name' => 'Frank Schätzing'], ['name' => ' ']],
				'publishers' => [['name' => 'Fischer Taschenbuch Verlag']],
				'publish_date' => '2005-11',
				'identifiers' => ['isbn_10' => ['3596164532']],
				'cover' => ['large' => 'https://covers.openlibrary.org/b/id/11404291-L.jpg'],
				'url' => 'https://openlibrary.org/books/OL1M/Der_Schwarm',
			]]);

		$candidates = (new OpenLibrary($http))->search('978-3-596-16453-0', '9783596164530');

		$this->assertCount(1, $candidates);
		$this->assertSame('Der Schwarm', $candidates[0]->title);
		$this->assertSame(['Frank Schätzing'], $candidates[0]->authors);
		$this->assertSame('3596164532', $candidates[0]->isbn);
		$this->assertSame('Fischer Taschenbuch Verlag', $candidates[0]->publisher);
		$this->assertSame('openlibrary:11404291', $candidates[0]->cover);
	}

	public function testTextSearchReturnsWorks(): void {
		$http = $this->createMock(HttpFetcher::class);
		$http->method('json')->willReturn(['docs' => [
			['key' => '/works/OL1W', 'title' => 'Der Proceß', 'author_name' => ['Franz Kafka'], 'first_publish_year' => 1925, 'cover_i' => 997423, 'language' => ['ger']],
			['key' => '/works/OL2W', 'title' => 'The Trial', 'language' => ['eng', 'ger']],
			['key' => '/works/OL3W'],
		]]);

		$candidates = (new OpenLibrary($http))->search('kafka process', null);

		$this->assertCount(2, $candidates);
		$this->assertSame('1925', $candidates[0]->published);
		$this->assertSame('de', $candidates[0]->language);
		$this->assertNull($candidates[0]->isbn, 'a work has many ISBNs');
		$this->assertSame('openlibrary:997423', $candidates[0]->cover);
		$this->assertNull($candidates[1]->language, 'works in several languages have none');
		$this->assertNull($candidates[1]->cover);
	}

	public function testCoverUrlOnlyAcceptsIds(): void {
		$source = new OpenLibrary($this->createMock(HttpFetcher::class));

		$this->assertSame('https://covers.openlibrary.org/b/id/997423-L.jpg', $source->coverUrl('997423'));
		$this->assertNull($source->coverUrl('997423/../x'));
	}
}
