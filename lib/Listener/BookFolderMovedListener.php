<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Listener;

use OCA\BookLibrary\Service\LibraryService;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\Files\Events\Node\NodeRenamedEvent;
use OCP\Files\Folder;
use OCP\Files\Mount\IMountManager;
use OCP\Files\Mount\IMovableMount;
use OCP\IUserManager;
use Psr\Log\LoggerInterface;

/**
 * Keeps the files shared with the user in place when they move a folder in
 * their library within one request, e.g. a book to another shelf, or rename
 * a shelf.
 *
 * A file shared with the user is a mount of its own. When its folder is
 * moved, the sharing app moves the share along, but the mount manager of
 * the request keeps the mount at the old place. Whatever reads the moved
 * folder in the same request, like the app showing the book after moving
 * it, then misses the EPUB ("Book not found"), and listing the folders
 * creates a stray folder for the old place. This moves the mounts in the
 * mount manager too, or the whole mount if the sharing app did not do it
 * yet. Moves outside of the library are left to Nextcloud: they return
 * before any mount is looked up.
 *
 * @template-implements IEventListener<NodeRenamedEvent>
 */
class BookFolderMovedListener implements IEventListener {
	public function __construct(
		private LibraryService $library,
		private IUserManager $userManager,
		private IMountManager $mountManager,
		private LoggerInterface $logger,
	) {
	}

	#[\Override]
	public function handle(Event $event): void {
		if (!$event instanceof NodeRenamedEvent || !$event->getTarget() instanceof Folder) {
			return;
		}
		$from = $event->getSource()->getPath();
		$to = $event->getTarget()->getPath();
		$source = $this->splitPath($from);
		$target = $this->splitPath($to);
		if ($source === null || $target === null || $source['user'] !== $target['user']) {
			return;
		}
		$user = $this->userManager->get($source['user']);
		if ($user === null) {
			return;
		}
		$library = rtrim($this->library->getLibraryPath($user), '/') . '/';
		if (!str_starts_with($source['path'], $library) || !str_starts_with($target['path'], $library)) {
			return;
		}

		$from = rtrim($from, '/');
		$to = rtrim($to, '/');
		foreach ($this->mountManager->findIn($from) as $mount) {
			if (!$mount instanceof IMovableMount || $mount->getMountType() !== 'shared') {
				continue;
			}
			$mountPoint = $mount->getMountPoint();
			if (str_starts_with($mountPoint, $to . '/')) {
				// moved by the sharing app already, but still known at the old place
				$this->mountManager->moveMount($from . substr($mountPoint, strlen($to)), $mountPoint);
				continue;
			}
			// the mount sets up its storage only when used, and a share mount
			// can't be moved without it
			if ($mount->getStorage() === null) {
				continue;
			}
			$newMountPoint = $to . substr($mountPoint, strlen($from));
			if ($mount->moveMount(rtrim($newMountPoint, '/'))) {
				$this->mountManager->moveMount($mountPoint, $mount->getMountPoint());
			} else {
				$this->logger->warning('Could not move ' . $mountPoint . ' along with its book folder to ' . $newMountPoint);
			}
		}
	}

	/**
	 * "/alice/files/books/Emma" → user "alice", path "/books/Emma"
	 *
	 * @return ?array{user: string, path: string} null for paths outside of a user's files
	 */
	private function splitPath(string $path): ?array {
		$parts = explode('/', $path, 4);
		if (count($parts) < 4 || $parts[0] !== '' || $parts[1] === '' || $parts[2] !== 'files') {
			return null;
		}
		return ['user' => $parts[1], 'path' => '/' . rtrim($parts[3], '/')];
	}
}
