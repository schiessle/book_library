<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Tests\Unit\Highlights;

use OCA\BookLibrary\Db\HighlightLink;
use OCA\BookLibrary\Db\HighlightLinkMapper;
use OCA\BookLibrary\Highlights\BookMatcher;
use OCA\BookLibrary\Highlights\Highlight;
use OCA\BookLibrary\Highlights\HighlightFormatter;
use OCA\BookLibrary\Highlights\HighlightSyncService;
use OCA\BookLibrary\Highlights\IHighlightProvider;
use OCA\BookLibrary\Highlights\ProviderRegistry;
use OCA\BookLibrary\Highlights\RemoteBook;
use OCA\BookLibrary\Highlights\SettingField;
use OCA\BookLibrary\Service\HistoryService;
use OCA\BookLibrary\Service\LibraryException;
use OCA\BookLibrary\Service\LibraryService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\File;
use OCP\IDateTimeFormatter;
use OCP\IL10N;
use OCP\IUser;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class HighlightSyncServiceTest extends TestCase {
	private const BOOK_ID = 42;

	private IHighlightProvider&MockObject $provider;
	private HighlightLinkMapper&MockObject $links;
	private LibraryService&MockObject $library;
	private IUser&MockObject $user;
	private HighlightSyncService $service;
	private ?string $written = null;
	private ?HighlightLink $saved = null;

	protected function setUp(): void {
		parent::setUp();
		$this->provider = $this->createMock(IHighlightProvider::class);
		$this->provider->method('getId')->willReturn('pocketbook');
		$this->provider->method('getName')->willReturn('PocketBook');
		$this->provider->method('getAccount')->willReturn('jane@example.com');
		$this->provider->method('getSettingFields')->willReturn([
			new SettingField('email', 'Email address', SettingField::TYPE_EMAIL),
			new SettingField('password', 'Password', SettingField::TYPE_PASSWORD),
			new SettingField('shop', 'Book store', required: false),
		]);
		$registry = $this->createMock(ProviderRegistry::class);
		$registry->method('getProvider')->willReturnCallback(fn (string $id) => $id === 'pocketbook' ? $this->provider : null);
		$registry->method('getProviders')->willReturn(['pocketbook' => $this->provider]);

		$this->links = $this->createMock(HighlightLinkMapper::class);
		$this->links->method('insert')->willReturnCallback(fn (HighlightLink $link) => $this->saved = $link);
		$this->links->method('update')->willReturnCallback(fn (HighlightLink $link) => $this->saved = $link);

		$this->library = $this->createMock(LibraryService::class);
		$this->library->method('getBook')->willReturn([
			'id' => self::BOOK_ID,
			'title' => 'Pride and Prejudice',
			'authors' => [['name' => 'Jane Austen', 'sortName' => 'Austen, Jane']],
			'isbn' => null,
		]);
		$epub = $this->createMock(File::class);
		$epub->method('getName')->willReturn('pride.epub');
		$epub->method('getSize')->willReturn(1234);
		$epub->method('hash')->willReturn('00112233445566778899aabbccddeeff');
		$this->library->method('getEpubFile')->willReturn($epub);
		$this->library->method('setHighlights')->willReturnCallback(function (IUser $user, int $id, string $content): void {
			$this->written = $content;
		});

		$dateFormatter = $this->createMock(IDateTimeFormatter::class);
		$dateFormatter->method('formatDate')->willReturn('27.12.2026');
		$timeFactory = $this->createMock(ITimeFactory::class);
		$timeFactory->method('getTime')->willReturn(1798372800);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(fn (string $text, array $params = []) => vsprintf($text, $params));
		$this->user = $this->createMock(IUser::class);
		$this->user->method('getUID')->willReturn('jane');

		$this->service = new HighlightSyncService($registry, $this->links, $this->library, new BookMatcher(), new HighlightFormatter(), $dateFormatter, $timeFactory, $l10n, $this->createMock(HistoryService::class));
	}

	private function existingLink(array $imported): void {
		$link = new HighlightLink();
		$link->setId(1);
		$link->setUserId('jane');
		$link->setFolderId(self::BOOK_ID);
		$link->setProvider('pocketbook');
		$link->setRemoteId('hash-1');
		$link->setRemoteTitle('Pride and Prejudice');
		$link->setImportedIds($imported);
		$this->links->method('find')->willReturn($link);
	}

	public function testTheFirstSyncFindsTheBookAndWritesTheHighlightsWithoutHeading(): void {
		$this->links->method('find')->willThrowException(new DoesNotExistException(''));
		$this->library->method('getHighlights')->willReturn('');
		$this->provider->method('listBooks')->willReturn([
			new RemoteBook('hash-2', 'Emma', ['Jane Austen']),
			new RemoteBook('hash-1', 'Pride and Prejudice', ['Jane Austen'], md5: '00112233445566778899AABBCCDDEEFF'),
		]);
		$this->provider->expects($this->once())->method('getHighlights')->with('jane', 'hash-1', [])->willReturn([
			new Highlight('b', 'Second', cfi: 'epubcfi(/6/8!/4:0)', page: 7, endPage: 8),
			new Highlight('a', 'First', 'My note', cfi: 'epubcfi(/6/4!/4:0)', page: 3),
		]);

		$result = $this->service->sync($this->user, self::BOOK_ID, 'pocketbook');

		$this->assertSame('synced', $result['status']);
		$this->assertSame(2, $result['added']);
		$this->assertSame('Pride and Prejudice', $result['remoteTitle']);
		$this->assertSame("> First\n\nPage 3\n\n**Note:** My note\n\n> Second\n\nPages 7–8\n", $this->written);
		$this->assertSame('hash-1', $this->saved?->getRemoteId());
		$this->assertSame(['b', 'a'], $this->saved?->getImportedIds());
	}

	public function testLaterSyncsAppendOnlyNewHighlightsBelowAHeading(): void {
		$this->existingLink(['a']);
		$this->library->method('getHighlights')->willReturn("> First\n\n> It is a truth universally acknowledged, that a single man\n");
		$this->provider->expects($this->never())->method('listBooks');
		$this->provider->method('getHighlights')->with('jane', 'hash-1', ['a'])->willReturn([
			new Highlight('a', 'First'),
			new Highlight('c', 'Third'),
			// imported before by another tool
			new Highlight('d', 'It is a truth universally acknowledged, that a single man'),
		]);

		$result = $this->service->sync($this->user, self::BOOK_ID, 'pocketbook');

		$this->assertSame(1, $result['added']);
		$this->assertSame(
			"> First\n\n> It is a truth universally acknowledged, that a single man\n\n## PocketBook sync 27.12.2026\n\n> Third\n",
			$this->written,
		);
		$this->assertSame(['a', 'c', 'd'], $this->saved?->getImportedIds());
	}

	public function testNothingIsWrittenWithoutNewHighlights(): void {
		$this->existingLink(['a']);
		$this->library->method('getHighlights')->willReturn('> First');
		$this->library->expects($this->never())->method('setHighlights');
		$this->provider->method('getHighlights')->willReturn([new Highlight('a', 'First')]);

		$result = $this->service->sync($this->user, self::BOOK_ID, 'pocketbook');

		$this->assertSame('synced', $result['status']);
		$this->assertSame(0, $result['added']);
		$this->assertSame(1, $result['total']);
	}

	public function testAllHighlightsAreImportedAgainIfTheFileWasDeleted(): void {
		$this->existingLink(['a', 'b']);
		$this->library->method('getHighlights')->willReturn("\n");
		$this->provider->expects($this->once())->method('getHighlights')->with('jane', 'hash-1', [])->willReturn([
			new Highlight('a', 'First'),
			new Highlight('b', 'Second'),
		]);

		$result = $this->service->sync($this->user, self::BOOK_ID, 'pocketbook');

		$this->assertSame(2, $result['added']);
		$this->assertSame("> First\n\n> Second\n", $this->written);
		$this->assertSame(['a', 'b'], $this->saved?->getImportedIds());
	}

	public function testABookWithoutHighlightsHasTotalZero(): void {
		$this->existingLink([]);
		$this->library->method('getHighlights')->willReturn('');
		$this->library->expects($this->never())->method('setHighlights');
		$this->provider->method('getHighlights')->willReturn([]);

		$result = $this->service->sync($this->user, self::BOOK_ID, 'pocketbook');

		$this->assertSame(0, $result['added']);
		$this->assertSame(0, $result['total']);
	}

	public function testTheUserChoosesIfTheBookIsNotClear(): void {
		$this->links->method('find')->willThrowException(new DoesNotExistException(''));
		$this->links->expects($this->never())->method('insert');
		$this->provider->method('listBooks')->willReturn([
			new RemoteBook('hash-2', 'Emma', ['Jane Austen']),
			new RemoteBook('hash-3', 'Persuasion'),
		]);
		$this->provider->expects($this->never())->method('getHighlights');

		$result = $this->service->sync($this->user, self::BOOK_ID, 'pocketbook');

		$this->assertSame('choose', $result['status']);
		$this->assertSame(['hash-2', 'hash-3'], array_column($result['candidates'], 'id'));
		$this->assertNull($this->written);
	}

	public function testTheChosenBookIsLinked(): void {
		$this->existingLink(['a']);
		$this->library->method('getHighlights')->willReturn('');
		$this->provider->method('listBooks')->willReturn([new RemoteBook('hash-3', 'Persuasion')]);
		// another book: the highlights imported from the old one don't count
		$this->provider->expects($this->once())->method('getHighlights')->with('jane', 'hash-3', [])->willReturn([new Highlight('a', 'Other book')]);

		$result = $this->service->sync($this->user, self::BOOK_ID, 'pocketbook', 'hash-3');

		$this->assertSame(1, $result['added']);
		$this->assertSame('Persuasion', $this->saved?->getRemoteTitle());
	}

	public function testAnUnknownChosenBookIsRejected(): void {
		$this->existingLink([]);
		$this->provider->method('listBooks')->willReturn([new RemoteBook('hash-3', 'Persuasion')]);

		$this->expectException(LibraryException::class);
		$this->service->sync($this->user, self::BOOK_ID, 'pocketbook', 'hash-9');
	}

	public function testAnUnknownServiceIsRejected(): void {
		$this->expectException(LibraryException::class);
		$this->expectExceptionMessage('Unknown highlight service');
		$this->service->sync($this->user, self::BOOK_ID, 'kobo');
	}

	public function testConnectPassesOnlyTheFieldsOfTheService(): void {
		$this->provider->expects($this->once())->method('connect')
			->with('jane', ['email' => 'jane@example.com', 'password' => ' secret ', 'shop' => '']);

		$this->service->connect($this->user, 'pocketbook', [
			'email' => ' jane@example.com ',
			'password' => ' secret ',
			'other' => 'ignored',
		]);
	}

	public function testConnectRequiresTheRequiredFields(): void {
		$this->provider->expects($this->never())->method('connect');

		$this->expectException(LibraryException::class);
		$this->expectExceptionMessage('Please fill in Password');
		$this->service->connect($this->user, 'pocketbook', ['email' => 'jane@example.com']);
	}

	public function testDisconnectForgetsTheLinkedBooks(): void {
		$this->provider->expects($this->once())->method('disconnect')->with('jane');
		$this->links->expects($this->once())->method('deleteByProvider')->with('jane', 'pocketbook');

		$this->service->disconnect($this->user, 'pocketbook');
	}
}
