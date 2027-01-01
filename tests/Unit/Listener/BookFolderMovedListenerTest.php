<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Tests\Unit\Listener;

use OCA\BookLibrary\Listener\BookFolderMovedListener;
use OCA\BookLibrary\Service\LibraryService;
use OCP\Files\Events\Node\NodeRenamedEvent;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\Mount\IMountManager;
use OCP\Files\Mount\IMountPoint;
use OCP\Files\Mount\IMovableMount;
use OCP\Files\Storage\IStorage;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class BookFolderMovedListenerTest extends TestCase {
	private IMountManager&MockObject $mountManager;
	private BookFolderMovedListener $listener;
	/** @var array<string, string> the moved mount points, old => new */
	private array $moved = [];

	protected function setUp(): void {
		parent::setUp();
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$userManager = $this->createMock(IUserManager::class);
		$userManager->method('get')->willReturnCallback(fn (string $uid) => $uid === 'alice' ? $user : null);
		$library = $this->createMock(LibraryService::class);
		$library->method('getLibraryPath')->willReturn('/books');
		$this->mountManager = $this->createMock(IMountManager::class);
		$this->mountManager->method('moveMount')->willReturnCallback(function (string $from, string $to): void {
			$this->moved[$from] = $to;
		});
		$this->listener = new BookFolderMovedListener($library, $userManager, $this->mountManager, $this->createMock(LoggerInterface::class));
	}

	/**
	 * The mounts in the moved folder, by mount point
	 *
	 * @param array<string, string> $mounts mount types by mount point
	 */
	private function mountsIn(string $folder, array $mounts): void {
		$found = [];
		foreach ($mounts as $mountPoint => $type) {
			$found[] = $this->mount($mountPoint, $type);
		}
		$this->mountManager->method('findIn')->with($folder)->willReturn($found);
	}

	private function mount(string $mountPoint, string $type): IMountPoint&IMovableMount&MockObject {
		$mount = $this->createMockForIntersectionOfInterfaces([IMountPoint::class, IMovableMount::class]);
		$mount->method('getMountType')->willReturn($type);
		$mount->method('getStorage')->willReturn($this->createMock(IStorage::class));
		$mount->method('getMountPoint')->willReturnCallback(function () use (&$mountPoint) {
			return $mountPoint;
		});
		$mount->method('moveMount')->willReturnCallback(function (string $target) use (&$mountPoint) {
			$mountPoint = $target . '/';
			return true;
		});
		return $mount;
	}

	private function move(string $from, string $to, string $class = Folder::class): void {
		$source = $this->createMock($class);
		$source->method('getPath')->willReturn($from);
		$target = $this->createMock($class);
		$target->method('getPath')->willReturn($to);
		$this->listener->handle(new NodeRenamedEvent($source, $target));
	}

	public function testABookMovedToAShelfTakesItsSharedEpubAlong(): void {
		$this->mountsIn('/alice/files/books/Emma', ['/alice/files/books/Emma/emma.epub/' => 'shared']);

		$this->move('/alice/files/books/Emma', '/alice/files/books/Classics/Emma');

		$this->assertSame(['/alice/files/books/Emma/emma.epub/' => '/alice/files/books/Classics/Emma/emma.epub/'], $this->moved);
	}

	public function testRenamingAShelfMovesTheSharesOfAllItsBooks(): void {
		$this->mountsIn('/alice/files/books/Old', [
			'/alice/files/books/Old/Dune/dune.epub/' => 'shared',
			'/alice/files/books/Old/Emma/emma.epub/' => 'shared',
			'/alice/files/books/Old/Emma/external/' => 'external',
		]);

		$this->move('/alice/files/books/Old', '/alice/files/books/New');

		$this->assertSame([
			'/alice/files/books/Old/Dune/dune.epub/' => '/alice/files/books/New/Dune/dune.epub/',
			'/alice/files/books/Old/Emma/emma.epub/' => '/alice/files/books/New/Emma/emma.epub/',
		], $this->moved);
	}

	public function testAMountMovedByTheSharingAppIsMovedInTheMountManager(): void {
		// the sharing app moved the mount, but the mount manager still has it at the old place
		$this->mountsIn('/alice/files/books/Emma', ['/alice/files/books/Classics/Emma/emma.epub/' => 'shared']);

		$this->move('/alice/files/books/Emma', '/alice/files/books/Classics/Emma');

		$this->assertSame(['/alice/files/books/Emma/emma.epub/' => '/alice/files/books/Classics/Emma/emma.epub/'], $this->moved);
	}

	public static function movesOutsideOfTheLibrary(): array {
		return [
			'outside of the library' => ['/alice/files/Photos/2026', '/alice/files/Photos/2025'],
			'out of the library' => ['/alice/files/books/Emma', '/alice/files/Emma'],
			'into the library' => ['/alice/files/Emma', '/alice/files/books/Emma'],
			'the library itself' => ['/alice/files/books', '/alice/files/library'],
			'a folder next to the library' => ['/alice/files/books-old/Emma', '/alice/files/books-old/Classics/Emma'],
			'not in the files of a user' => ['/alice/files_trashbin/files/books/Emma', '/alice/files_trashbin/files/books/Classics/Emma'],
			'an unknown user' => ['/bob/files/books/Emma', '/bob/files/books/Classics/Emma'],
		];
	}

	#[DataProvider('movesOutsideOfTheLibrary')]
	public function testMovesOutsideOfTheLibraryDoNotLookUpMounts(string $from, string $to): void {
		$this->mountManager->expects($this->never())->method('findIn');

		$this->move($from, $to);
	}

	public function testMovedFilesAreLeftToNextcloud(): void {
		$this->mountManager->expects($this->never())->method('findIn');

		$this->move('/alice/files/books/Emma/emma.epub', '/alice/files/books/Emma/renamed.epub', File::class);
	}
}
