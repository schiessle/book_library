<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Tests\Unit\Service;

use OCA\BookLibrary\Db\BookShare;
use OCA\BookLibrary\Db\BookShareMapper;
use OCA\BookLibrary\Service\LibraryService;
use OCA\BookLibrary\Service\SharedBookDeletions;
use OCA\BookLibrary\Service\ShareNotifications;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\Node;
use OCP\IUser;
use OCP\IUserManager;
use OCP\Share\IManager as IShareManager;
use OCP\Share\IShare;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class SharedBookDeletionsTest extends TestCase {
	private const EPUB = '/alice/files/books/Classics/Emma/emma.epub';

	private BookShareMapper&MockObject $mapper;
	private ShareNotifications&MockObject $notifications;
	private SharedBookDeletions $deletions;
	private BookShare $link;
	/** where the shared EPUB is in alice's files, null if it isn't (in the trash bin) */
	private ?string $epubPath = self::EPUB;

	protected function setUp(): void {
		parent::setUp();
		$alice = $this->createMock(IUser::class);
		$alice->method('getUID')->willReturn('alice');
		$userManager = $this->createMock(IUserManager::class);
		$userManager->method('get')->willReturnCallback(fn (string $uid) => $uid === 'alice' ? $alice : null);
		$library = $this->createMock(LibraryService::class);
		$library->method('getLibraryPath')->willReturn('/books');

		$this->link = new BookShare();
		$this->link->setShareId(5);
		$this->link->setOwnerId('alice');
		$this->link->setRecipientId('bob');
		$this->mapper = $this->createMock(BookShareMapper::class);
		$this->mapper->method('findByOwner')->willReturnCallback(fn () => [$this->link]);

		$share = $this->createMock(IShare::class);
		$share->method('getNodeId')->willReturn(7);
		$shareManager = $this->createMock(IShareManager::class);
		$shareManager->method('getShareById')->with('ocinternal:5')->willReturn($share);
		$userFolder = $this->createMock(Folder::class);
		$userFolder->method('getFirstNodeById')->with(7)->willReturnCallback(function () {
			if ($this->epubPath === null) {
				return null;
			}
			$file = $this->createMock(File::class);
			$file->method('getPath')->willReturn($this->epubPath);
			return $file;
		});
		$rootFolder = $this->createMock(IRootFolder::class);
		$rootFolder->method('getUserFolder')->with('alice')->willReturn($userFolder);
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn(1000);

		$this->notifications = $this->createMock(ShareNotifications::class);
		$this->deletions = new SharedBookDeletions($library, $this->mapper, $shareManager, $rootFolder, $userManager, $this->notifications, $time);
	}

	private function node(string $path): Node&MockObject {
		$node = $this->createMock(Node::class);
		$node->method('getPath')->willReturn($path);
		return $node;
	}

	public static function deletesOfTheBook(): array {
		return [
			'the EPUB file' => [self::EPUB],
			'the book folder' => ['/alice/files/books/Classics/Emma'],
			'the shelf' => ['/alice/files/books/Classics'],
			'the library' => ['/alice/files/books'],
		];
	}

	#[DataProvider('deletesOfTheBook')]
	public function testTheRecipientIsToldWhenTheOwnerDeletesTheBook(string $path): void {
		$this->mapper->expects($this->once())->method('update')->with($this->link);
		$this->notifications->expects($this->once())->method('shareEnded')->with($this->link, 'emma.epub');

		$this->deletions->beforeDelete($this->node($path));
		$this->assertTrue($this->deletions->isBeingDeleted(5));
		$this->deletions->afterDelete();

		$this->assertSame(1000, $this->link->getDeletedAt());
		$this->assertFalse($this->deletions->isBeingDeleted(5));
	}

	public static function otherDeletes(): array {
		return [
			'another book' => ['/alice/files/books/Classics/Persuasion'],
			'a file next to the EPUB' => ['/alice/files/books/Classics/Emma/README.md'],
			'a folder with a similar name' => ['/alice/files/books/Classics/Em'],
		];
	}

	#[DataProvider('otherDeletes')]
	public function testOtherDeletesInTheLibraryTellNobody(string $path): void {
		$this->notifications->expects($this->never())->method('shareEnded');

		$this->deletions->beforeDelete($this->node($path));
		$this->deletions->afterDelete();
	}

	public static function outsideOfTheLibrary(): array {
		return [
			'other files' => ['/alice/files/Photos/cat.jpg'],
			'a folder with a similar name' => ['/alice/files/books-old/Emma'],
			'the trash bin' => ['/alice/files_trashbin/files/Emma.d123'],
			'an unknown user' => ['/nobody/files/books/Emma'],
		];
	}

	#[DataProvider('outsideOfTheLibrary')]
	public function testDeletesOutsideOfTheLibraryDoNotLookUpShares(string $path): void {
		$this->mapper->expects($this->never())->method('findByOwner');

		$this->deletions->beforeDelete($this->node($path));
	}

	public function testABookDeletedBeforeIsNotToldAgain(): void {
		$this->link->setDeletedAt(500);
		$this->notifications->expects($this->never())->method('shareEnded');

		$this->deletions->beforeDelete($this->node('/alice/files/books/Classics/Emma'));
		$this->deletions->afterDelete();
	}

	public function testARestoredBookIsSharedAgainWithoutTellingTheRecipient(): void {
		$this->link->setDeletedAt(500);
		$this->notifications->expects($this->never())->method($this->anything());

		$this->deletions->restored($this->node('/alice/files/books/Classics/Emma'));

		$this->assertNull($this->link->getDeletedAt());
	}

	public function testRestoringSomethingElseKeepsTheBookDeleted(): void {
		$this->link->setDeletedAt(500);
		$this->epubPath = null; // still in the trash bin

		$this->deletions->restored($this->node('/alice/files/books/Classics/Persuasion'));

		$this->assertSame(500, $this->link->getDeletedAt());
	}
}
