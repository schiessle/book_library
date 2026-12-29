<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Tests\Unit\Highlights;

use OCA\BookLibrary\Highlights\Highlight;
use OCA\BookLibrary\Highlights\HighlightProviderException;
use OCA\BookLibrary\Highlights\PocketBook\PocketBookClient;
use OCA\BookLibrary\Highlights\PocketBook\PocketBookException;
use OCA\BookLibrary\Highlights\PocketBook\PocketBookProvider;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Config\IUserConfig;
use OCP\IL10N;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class PocketBookProviderTest extends TestCase {
	private const NOW = 1798372800;
	private const SHOPS = [
		['alias' => 'knv', 'name' => 'Bookshop One', 'shopId' => '1'],
		['alias' => 'knv', 'name' => 'Bookshop Two', 'shopId' => '2'],
	];

	private PocketBookClient&MockObject $client;
	private IUserConfig&MockObject $userConfig;
	private PocketBookProvider $provider;
	/** @var array<string, array{string|int, int}> stored values and flags by key */
	private array $stored = [];

	protected function setUp(): void {
		parent::setUp();
		$this->client = $this->createMock(PocketBookClient::class);
		$this->userConfig = $this->createMock(IUserConfig::class);
		$this->userConfig->method('setValueString')->willReturnCallback(function (string $user, string $app, string $key, string $value, bool $lazy = false, int $flags = 0): bool {
			$this->stored[$key] = [$value, $flags];
			return true;
		});
		$this->userConfig->method('setValueInt')->willReturnCallback(function (string $user, string $app, string $key, int $value): bool {
			$this->stored[$key] = [$value, 0];
			return true;
		});
		$this->userConfig->method('getValueString')->willReturnCallback(fn (string $user, string $app, string $key, string $default = '') => (string)($this->stored[$key][0] ?? $default));
		$this->userConfig->method('getValueInt')->willReturnCallback(fn (string $user, string $app, string $key, int $default = 0) => (int)($this->stored[$key][0] ?? $default));
		$this->userConfig->method('deleteUserConfig')->willReturnCallback(function (string $user, string $app, string $key): void {
			unset($this->stored[$key]);
		});
		$timeFactory = $this->createMock(ITimeFactory::class);
		$timeFactory->method('getTime')->willReturn(self::NOW);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$this->provider = new PocketBookProvider($this->client, $this->userConfig, $timeFactory, $l10n, $this->createMock(LoggerInterface::class));
	}

	private function connected(int $expires): void {
		$this->stored = [
			'pocketbook_account' => ['jane@example.com', 0],
			'pocketbook_shop' => ['Bookshop Two', 0],
			'pocketbook_access_token' => ['access', 1],
			'pocketbook_refresh_token' => ['refresh', 1],
			'pocketbook_expires' => [$expires, 0],
		];
	}

	public function testConnectTriesTheStoresAndKeepsOnlyTheTokens(): void {
		$this->client->method('shops')->with('jane@example.com')->willReturn(self::SHOPS);
		$this->client->expects($this->exactly(2))->method('login')
			->willReturnCallback(fn (array $shop) => $shop['shopId'] === '1'
				? throw new PocketBookException('refused', 401)
				: ['accessToken' => 'access', 'refreshToken' => 'refresh', 'expiresIn' => 7200]);

		$this->provider->connect('jane', ['email' => 'jane@example.com', 'password' => 'secret', 'shop' => '']);

		$this->assertSame(['access', IUserConfig::FLAG_SENSITIVE], $this->stored['pocketbook_access_token']);
		$this->assertSame(['refresh', IUserConfig::FLAG_SENSITIVE], $this->stored['pocketbook_refresh_token']);
		$this->assertSame(self::NOW + 7200, $this->stored['pocketbook_expires'][0]);
		$this->assertSame('jane@example.com (Bookshop Two)', $this->provider->getAccount('jane'));
		$this->assertStringNotContainsString('secret', serialize($this->stored));
	}

	public function testConnectOnlyTriesTheChosenStore(): void {
		$this->client->method('shops')->willReturn(self::SHOPS);
		$this->client->expects($this->once())->method('login')
			->with(self::SHOPS[1], 'jane@example.com', 'secret')
			->willReturn(['accessToken' => 'access', 'refreshToken' => 'refresh', 'expiresIn' => 7200]);

		$this->provider->connect('jane', ['email' => 'jane@example.com', 'password' => 'secret', 'shop' => 'two']);
	}

	public function testAWrongPasswordIsReported(): void {
		$this->client->method('shops')->willReturn(self::SHOPS);
		$this->client->method('login')->willThrowException(new PocketBookException('refused', 400));

		$this->expectException(HighlightProviderException::class);
		$this->expectExceptionMessage('Could not log in to the PocketBook cloud, please check your email address and password');
		$this->provider->connect('jane', ['email' => 'jane@example.com', 'password' => 'wrong']);
	}

	public function testNotConnectedWithoutRefreshToken(): void {
		$this->assertNull($this->provider->getAccount('jane'));
		$this->expectException(HighlightProviderException::class);
		$this->provider->listBooks('jane');
	}

	public function testAnExpiredAccessTokenIsRenewed(): void {
		$this->connected(self::NOW + 60);
		$this->client->expects($this->once())->method('renew')->with('access', 'refresh')
			->willReturn(['accessToken' => 'new-access', 'refreshToken' => 'new-refresh', 'expiresIn' => 7200]);
		$this->client->expects($this->once())->method('books')->with('new-access')->willReturn([]);

		$this->provider->listBooks('jane');

		$this->assertSame('new-refresh', $this->stored['pocketbook_refresh_token'][0]);
	}

	public function testARefusedRenewalDisconnects(): void {
		$this->connected(self::NOW - 1);
		$this->client->method('renew')->willThrowException(new PocketBookException('refused', 401));

		try {
			$this->provider->listBooks('jane');
			$this->fail('The expired login was not reported');
		} catch (HighlightProviderException $e) {
			$this->assertStringContainsString('expired', $e->getMessage());
		}
		$this->assertNull($this->provider->getAccount('jane'));
	}

	public function testBooksAreMapped(): void {
		$this->connected(self::NOW + 3600);
		$this->client->method('books')->willReturn([[
			'fast_hash' => 'abc',
			'title' => 'file title',
			'name' => 'pride.epub',
			'bytes' => 1234,
			'md5_hash' => base64_encode(hex2bin('00112233445566778899aabbccddeeff')),
			'metadata' => ['title' => 'Pride and Prejudice', 'authors' => 'Jane Austen, Someone Else', 'isbn' => '9783150118375'],
		], ['title' => 'no hash']]);

		$books = $this->provider->listBooks('jane');

		$this->assertCount(1, $books);
		$this->assertSame('abc', $books[0]->id);
		$this->assertSame('Pride and Prejudice', $books[0]->title);
		$this->assertSame(['Jane Austen', 'Someone Else'], $books[0]->authors);
		$this->assertSame('00112233445566778899aabbccddeeff', $books[0]->md5);
		$this->assertSame('pride.epub', $books[0]->fileName);
		$this->assertSame(1234, $books[0]->size);
	}

	public function testHighlightsAreMappedWithoutBookmarksAndImportedOnes(): void {
		$this->connected(self::NOW + 3600);
		$this->client->method('noteIds')->with('access', 'abc')->willReturn(['old', 'u1', 'u2']);
		$this->client->expects($this->exactly(2))->method('note')->willReturnCallback(fn (string $token, string $hash, string $uuid) => match ($uuid) {
			'u1' => [
				'type' => ['value' => 'note'],
				'color' => ['value' => 'yellow'],
				'note' => ['text' => 'My note'],
				'mark' => ['anchor' => '#epubcfi(/6/4!/4:0)', 'created' => 1674761618],
				'quotation' => ['begin' => '#epubcfi(/6/4!/4:2)', 'text' => 'A passage'],
			],
			'u2' => ['type' => ['value' => 'bookmark'], 'mark' => ['anchor' => '#epubcfi(/6/8!/4:0)']],
		});

		$highlights = $this->provider->getHighlights('jane', 'abc', ['old']);

		$this->assertEquals([new Highlight('u1', 'A passage', 'My note', '#epubcfi(/6/4!/4:2)', 1674761618, 'yellow')], $highlights);
	}

	public function testThePagesAreReadFromThePosition(): void {
		$this->connected(self::NOW + 3600);
		$this->client->method('noteIds')->willReturn(['one', 'two', 'none']);
		$this->client->method('note')->willReturnCallback(fn (string $token, string $hash, string $uuid) => [
			'type' => ['value' => 'note'],
			'quotation' => match ($uuid) {
				'one' => ['begin' => 'pbr:/page?page=56&offs=522#epubcfi(/6/48!/4/4/1)', 'end' => 'pbr:/page?page=56&offs=713#epubcfi(/6/48!/4/4/1:191)', 'text' => 'One page'],
				'two' => ['begin' => 'pbr:/page?page=56&offs=522#epubcfi(/6/48!/4/4/1)', 'end' => 'pbr:/page?page=57&offs=10#epubcfi(/6/48!/4/6/1:20)', 'text' => 'Two pages'],
				default => ['begin' => '#epubcfi(/6/4!/4:2)', 'text' => 'No page'],
			},
		]);

		$pages = array_map(fn (Highlight $h) => [$h->page, $h->endPage], $this->provider->getHighlights('jane', 'abc'));

		$this->assertSame([[56, null], [56, 57], [null, null]], $pages);
	}

	public function testDisconnectRemovesEverything(): void {
		$this->connected(self::NOW + 3600);

		$this->provider->disconnect('jane');

		$this->assertSame([], $this->stored);
	}
}
