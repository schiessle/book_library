<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Tests\Unit\Service;

use OCA\BookLibrary\Service\ShareLookup;
use OCP\IUser;
use OCP\IUserManager;
use OCP\Share\IManager as IShareManager;
use OCP\Share\IShare;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class ShareLookupTest extends TestCase {
	private function share(int $id, int $fileId, string $with, string $type = 'file', int $status = IShare::STATUS_ACCEPTED): IShare&MockObject {
		$share = $this->createMock(IShare::class);
		$share->method('getId')->willReturn((string)$id);
		$share->method('getNodeId')->willReturn($fileId);
		$share->method('getNodeType')->willReturn($type);
		$share->method('getSharedWith')->willReturn($with);
		$share->method('getStatus')->willReturn($status);
		return $share;
	}

	public function testTheSharesOfAllFilesAreFoundAtOnceSortedByName(): void {
		$owner = $this->createMock(IUser::class);
		$owner->method('getUID')->willReturn('alice');
		$shareManager = $this->createMock(IShareManager::class);
		$shareManager->expects($this->once())->method('getSharesBy')
			->with('alice', IShare::TYPE_USER, null, false, -1)
			->willReturn([
				$this->share(1, 10, 'joe'),
				$this->share(2, 10, 'eli', 'file', IShare::STATUS_PENDING),
				$this->share(3, 11, 'joe'),
				$this->share(4, 12, 'joe', 'folder'),
			]);
		$userManager = $this->createMock(IUserManager::class);
		$userManager->method('getDisplayName')->willReturnMap([['joe', 'Joe'], ['eli', 'Elisabeth']]);

		$byFile = (new ShareLookup($shareManager, $userManager))->byFile($owner);

		$this->assertSame([10, 11], array_keys($byFile));
		$this->assertSame([
			['id' => '2', 'userId' => 'eli', 'displayName' => 'Elisabeth', 'accepted' => false],
			['id' => '1', 'userId' => 'joe', 'displayName' => 'Joe', 'accepted' => true],
		], $byFile[10]);
	}
}
