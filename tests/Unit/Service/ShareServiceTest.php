<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Tests\Unit\Service;

use OCA\BookLibrary\BackgroundJob\ReceiveSharedBookJob;
use OCA\BookLibrary\Db\BookShare;
use OCA\BookLibrary\Db\BookShareMapper;
use OCA\BookLibrary\Service\LibraryException;
use OCA\BookLibrary\Service\LibraryService;
use OCA\BookLibrary\Service\SharedBookDeletions;
use OCA\BookLibrary\Service\ShareLookup;
use OCA\BookLibrary\Service\ShareNotifications;
use OCA\BookLibrary\Service\ShareService;
use OCP\App\IAppManager;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\BackgroundJob\IJobList;
use OCP\Constants;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IL10N;
use OCP\IUser;
use OCP\IUserManager;
use OCP\Lock\ILockingProvider;
use OCP\Lock\LockedException;
use OCP\Share\Exceptions\GenericShareException;
use OCP\Share\IAttributes;
use OCP\Share\IManager as IShareManager;
use OCP\Share\IShare;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class ShareServiceTest extends TestCase {
	private const BOOK = 42;

	private LibraryService&MockObject $library;
	private IShareManager&MockObject $shareManager;
	private BookShareMapper&MockObject $mapper;
	private IRootFolder&MockObject $rootFolder;
	private IAppManager&MockObject $appManager;
	private IJobList&MockObject $jobList;
	private ILockingProvider&MockObject $locking;
	private ShareNotifications&MockObject $notifications;
	private SharedBookDeletions&MockObject $deletions;
	private ShareService $service;
	private IUser $alice;
	private IUser $bob;
	private bool $appEnabled = true;
	/** @var list<BookShare> links inserted */
	private array $links = [];

	protected function setUp(): void {
		parent::setUp();
		$this->alice = $this->user('alice');
		$this->bob = $this->user('bob');
		$userManager = $this->createMock(IUserManager::class);
		$userManager->method('get')->willReturnCallback(fn (string $uid) => ['alice' => $this->alice, 'bob' => $this->bob][$uid] ?? null);
		$userManager->method('getDisplayName')->willReturnCallback(fn (string $uid) => ucfirst($uid));
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		$this->library = $this->createMock(LibraryService::class);
		$this->shareManager = $this->createMock(IShareManager::class);
		$this->mapper = $this->createMock(BookShareMapper::class);
		$this->mapper->method('insert')->willReturnCallback(function (BookShare $link) {
			$this->links[] = $link;
			return $link;
		});
		$this->rootFolder = $this->createMock(IRootFolder::class);
		$this->appManager = $this->createMock(IAppManager::class);
		$this->appManager->method('isEnabledForUser')->willReturnCallback(fn () => $this->appEnabled);
		$this->jobList = $this->createMock(IJobList::class);
		$this->locking = $this->createMock(ILockingProvider::class);
		$this->notifications = $this->createMock(ShareNotifications::class);
		$this->deletions = $this->createMock(SharedBookDeletions::class);
		$this->service = new ShareService(
			$this->library,
			new ShareLookup($this->shareManager, $userManager),
			$this->notifications,
			$this->deletions,
			$this->shareManager,
			$this->mapper,
			$this->rootFolder,
			$userManager,
			$this->appManager,
			$this->jobList,
			$this->locking,
			$l10n,
			$this->createMock(LoggerInterface::class),
		);
	}

	private function user(string $uid): IUser&MockObject {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		return $user;
	}

	private function epub(string $owner = 'alice'): File&MockObject {
		$file = $this->createMock(File::class);
		$file->method('getId')->willReturn(7);
		$file->method('getOwner')->willReturn($this->user($owner));
		$file->method('isShareable')->willReturn(true);
		return $file;
	}

	/**
	 * A share of alice's EPUB with bob
	 *
	 * @param ?string $book the id of alice's book in the attributes, null for a file shared in the Files app
	 */
	private function share(int $id = 5, ?string $book = '42', int $status = IShare::STATUS_ACCEPTED, int $type = IShare::TYPE_USER): IShare&MockObject {
		$attributes = $this->createMock(IAttributes::class);
		$attributes->method('getAttribute')->willReturnCallback(
			fn (string $scope, string $key) => $scope === 'book_library' && $key === 'book' ? $book : null,
		);
		$share = $this->createMock(IShare::class);
		$share->method('getId')->willReturn((string)$id);
		$share->method('getFullId')->willReturn('ocinternal:' . $id);
		$share->method('getShareType')->willReturn($type);
		$share->method('getNodeType')->willReturn('file');
		$share->method('getNodeId')->willReturn(7);
		$share->method('getShareOwner')->willReturn('alice');
		$share->method('getSharedWith')->willReturn('bob');
		$share->method('getTarget')->willReturn('/emma.epub');
		$share->method('getStatus')->willReturn($status);
		$share->method('getAttributes')->willReturn($attributes);
		return $share;
	}

	public function testABookIsSharedReadOnlyAndMarkedWithItsId(): void {
		$epub = $this->epub();
		$this->library->method('getEpubFile')->with($this->alice, self::BOOK)->willReturn($epub);
		$attributes = $this->createMock(IAttributes::class);
		$attributes->expects($this->once())->method('setAttribute')->with('book_library', 'book', '42')->willReturnSelf();
		$new = $this->createMock(IShare::class);
		$new->method('newAttributes')->willReturn($attributes);
		foreach (['setNode', 'setShareType', 'setSharedWith', 'setSharedBy', 'setPermissions', 'setAttributes'] as $setter) {
			$new->method($setter)->willReturnSelf();
		}
		$new->expects($this->once())->method('setNode')->with($epub);
		$new->expects($this->once())->method('setShareType')->with(IShare::TYPE_USER);
		$new->expects($this->once())->method('setSharedWith')->with('bob');
		$new->expects($this->once())->method('setPermissions')->with(Constants::PERMISSION_READ);
		$new->method('getFullId')->willReturn('ocinternal:5');
		$this->shareManager->method('newShare')->willReturn($new);
		$this->shareManager->expects($this->once())->method('createShare')->with($new)->willReturn($new);
		// accepted right away
		$this->shareManager->method('getShareById')->with('ocinternal:5')->willReturn($this->share());

		$result = $this->service->share($this->alice, self::BOOK, 'bob');

		$this->assertSame(['id' => '5', 'userId' => 'bob', 'displayName' => 'Bob', 'accepted' => true], $result);
	}

	public static function notShareable(): array {
		return [
			'unknown user' => ['nobody', 'alice', true, 'User not found'],
			'yourself' => ['alice', 'alice', true, 'You can\'t share a book with yourself'],
			'no EPUB' => ['bob', 'alice', false, 'Only books with an EPUB file can be shared'],
			'shared with the user' => ['bob', 'carol', true, 'Only your own books can be shared, this one was shared with you'],
		];
	}

	#[DataProvider('notShareable')]
	public function testBooksWhichCanNotBeShared(string $recipient, string $fileOwner, bool $hasEpub, string $message): void {
		$this->library->method('getEpubFile')->willReturn($hasEpub ? $this->epub($fileOwner) : null);
		$this->shareManager->expects($this->never())->method('createShare');

		$this->expectException(LibraryException::class);
		$this->expectExceptionMessage($message);
		$this->service->share($this->alice, self::BOOK, $recipient);
	}

	public function testTheReasonWhyNextcloudRefusesTheShareIsShown(): void {
		$this->library->method('getEpubFile')->willReturn($this->epub());
		$new = $this->createMock(IShare::class);
		foreach (['setNode', 'setShareType', 'setSharedWith', 'setSharedBy', 'setPermissions', 'setAttributes'] as $setter) {
			$new->method($setter)->willReturnSelf();
		}
		$new->method('newAttributes')->willReturn($this->createMock(IAttributes::class));
		$this->shareManager->method('newShare')->willReturn($new);
		$this->shareManager->method('createShare')->willThrowException(new GenericShareException('internal', 'Sharing is only allowed with group members'));

		$this->expectException(LibraryException::class);
		$this->expectExceptionMessage('Sharing is only allowed with group members');
		$this->service->share($this->alice, self::BOOK, 'bob');
	}

	public function testOnlySharesOfTheBookCanBeEnded(): void {
		$this->library->method('getEpubFile')->willReturn($this->epub());
		$other = $this->createMock(IShare::class);
		$other->method('getNodeId')->willReturn(8);
		$other->method('getShareOwner')->willReturn('alice');
		$this->shareManager->method('getShareById')->willReturn($other);
		$this->shareManager->expects($this->never())->method('deleteShare');

		$this->expectException(LibraryException::class);
		$this->service->unshare($this->alice, self::BOOK, '6');
	}

	public function testUnsharingDeletesTheShare(): void {
		$this->library->method('getEpubFile')->willReturn($this->epub());
		$share = $this->share();
		$this->shareManager->method('getShareById')->with('ocinternal:5')->willReturn($share);
		$this->shareManager->expects($this->once())->method('deleteShare')->with($share);

		$this->service->unshare($this->alice, self::BOOK, '5');
	}

	public function testAnAcceptedBookIsReceivedInTheBackground(): void {
		$this->jobList->expects($this->once())->method('add')->with(ReceiveSharedBookJob::class, ['shareId' => 5]);

		$this->service->accepted($this->share());
	}

	public function testOtherSharesAreLeftAlone(): void {
		$this->jobList->expects($this->never())->method('add');

		$this->service->accepted($this->share(5, null));
		$this->service->accepted($this->share(6, '42', IShare::STATUS_ACCEPTED, IShare::TYPE_GROUP));
	}

	public function testPendingBooksArePutIntoTheLibrary(): void {
		$known = new BookShare();
		$known->setShareId(1);
		$this->mapper->method('findAllReceived')->with('bob')->willReturn([$known]);
		$this->shareManager->method('getSharedWith')->with('bob', IShare::TYPE_USER)->willReturn([
			$this->share(1), // in the library already
			$this->share(2, null), // shared in the Files app
			$this->share(3, '42', IShare::STATUS_PENDING), // not accepted yet
			$this->share(4),
		]);
		$received = $this->createMock(File::class);
		$userFolder = $this->createMock(Folder::class);
		$userFolder->method('get')->with('/emma.epub')->willReturn($received);
		$this->rootFolder->method('getUserFolder')->with('bob')->willReturn($userFolder);
		$this->library->expects($this->once())->method('receiveSharedBook')
			->with($this->alice, self::BOOK, $this->bob, $received)
			->willReturn(99);

		$this->assertSame(1, $this->service->countPending($this->bob));
		$this->service->receivePending($this->bob);

		$this->assertCount(1, $this->links);
		$this->assertSame(4, $this->links[0]->getShareId());
		$this->assertSame(self::BOOK, $this->links[0]->getOwnerFolderId());
		$this->assertSame(99, $this->links[0]->getRecipientFolderId());
	}

	public function testABookWhichCanNotBePutIntoTheLibraryIsNotTriedAgain(): void {
		$this->mapper->method('findAllReceived')->willReturn([]);
		$this->shareManager->method('getSharedWith')->willReturn([$this->share()]);
		$userFolder = $this->createMock(Folder::class);
		$userFolder->method('get')->willReturn($this->createMock(File::class));
		$this->rootFolder->method('getUserFolder')->willReturn($userFolder);
		$this->library->method('receiveSharedBook')->willThrowException(new LibraryException('Moving a storage into a shared folder is not allowed'));
		$this->notifications->expects($this->once())->method('notReceived')->with($this->isInstanceOf(BookShare::class), 'emma.epub');

		$this->service->receivePending($this->bob);

		$this->assertCount(1, $this->links);
		$this->assertNull($this->links[0]->getRecipientFolderId());
	}

	public function testABookIsReceivedOnlyOnce(): void {
		$this->shareManager->method('getShareById')->willReturn($this->share());
		$this->mapper->method('existsForShare')->with(5)->willReturn(true);
		$this->library->expects($this->never())->method('receiveSharedBook');

		$this->service->receiveById(5);
	}

	public function testABookBeingReceivedIsNotReceivedAgain(): void {
		$this->shareManager->method('getShareById')->willReturn($this->share());
		$this->locking->method('acquireLock')->willThrowException(new LockedException('book_library/receive/5'));
		$this->library->expects($this->never())->method('receiveSharedBook');

		$this->service->receiveById(5);
	}

	public function testWithoutTheAppTheEpubStaysWhereTheShareIs(): void {
		$this->appEnabled = false;
		$this->shareManager->method('getShareById')->willReturn($this->share());
		$this->library->expects($this->never())->method('receiveSharedBook');

		$this->service->receiveById(5);

		$this->assertSame([], $this->links);
	}

	private function link(?int $deletedAt = null, ?int $recipientFolderId = 77): BookShare {
		$link = new BookShare();
		$link->setShareId(5);
		$link->setRecipientId('bob');
		$link->setRecipientFolderId($recipientFolderId);
		$link->setDeletedAt($deletedAt);
		return $link;
	}

	public function testTheRecipientIsToldWhenTheOwnerStopsSharing(): void {
		$link = $this->link();
		$this->mapper->method('findByShareId')->with(5)->willReturn($link);
		$this->notifications->expects($this->once())->method('shareEnded')->with($link, 'emma.epub');

		$this->service->ended($this->share(), true);
	}

	public function testTheBooksStayConnectedWhenTheShareEnds(): void {
		// for the ratings
		$link = $this->link();
		$this->mapper->method('findByShareId')->willReturn($link);
		$this->mapper->expects($this->never())->method('delete');
		$this->mapper->expects($this->once())->method('update')->with($link);

		$this->service->ended($this->share(), true);
		$this->assertNotNull($link->getEndedAt());
	}

	public function testABookWhichNeverGotIntoTheLibraryIsForgottenWhenTheShareEnds(): void {
		$link = $this->link(null, null);
		$this->mapper->method('findByShareId')->willReturn($link);
		$this->mapper->expects($this->once())->method('delete')->with($link);
		$this->mapper->expects($this->never())->method('update');

		$this->service->ended($this->share(), true);
	}

	public function testAShareWhichAlreadyEndedIsLeftAlone(): void {
		$link = $this->link();
		$link->setEndedAt(1000);
		$this->mapper->method('findByShareId')->willReturn($link);
		$this->mapper->expects($this->never())->method('update');
		$this->notifications->expects($this->never())->method('shareEnded');

		$this->service->ended($this->share(), true);
		$this->assertSame(1000, $link->getEndedAt());
	}

	public function testTheRecipientIsNotToldWhenTheyRemovedTheBook(): void {
		$this->mapper->method('findByShareId')->willReturn($this->link());
		$this->mapper->expects($this->once())->method('update');
		$this->notifications->expects($this->never())->method('shareEnded');

		$this->service->ended($this->share(), false);
	}

	public function testTheRecipientIsToldOnlyOnceAboutADeletedBook(): void {
		// told when the owner deleted it, the share ends when the trash bin is emptied
		$this->mapper->method('findByShareId')->willReturn($this->link(1000));
		$this->notifications->expects($this->never())->method('shareEnded');

		$this->service->ended($this->share(), true);
	}

	public function testTheShareOfABookBeingDeletedEndsWithoutTellingTwice(): void {
		$this->mapper->method('findByShareId')->willReturn($this->link());
		$this->deletions->method('isBeingDeleted')->with(5)->willReturn(true);
		$this->notifications->expects($this->never())->method('shareEnded');

		$this->service->ended($this->share(), true);
	}

	public function testSharesOfOtherFilesAreIgnoredWhenTheyEnd(): void {
		$this->mapper->method('findByShareId')->willThrowException(new DoesNotExistException(''));
		$this->mapper->expects($this->never())->method('delete');
		$this->mapper->expects($this->never())->method('update');
		$this->notifications->expects($this->never())->method('shareEnded');

		$this->service->ended($this->share(5, null), true);
	}

	public function testSharesWhichAreGoneEnd(): void {
		// e.g. the owner emptied the trash bin, no event for it
		$gone = $this->link(1000);
		$this->mapper->method('findAllReceived')->willReturn([$gone]);
		$this->shareManager->method('getSharedWith')->willReturn([]);
		$this->mapper->expects($this->once())->method('update')->with($gone);
		$this->notifications->expects($this->never())->method('shareEnded');

		$this->service->receivePending($this->bob);
		$this->assertNotNull($gone->getEndedAt());
	}
}
