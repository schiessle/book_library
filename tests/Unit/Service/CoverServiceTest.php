<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Tests\Unit\Service;

use OCA\BookLibrary\Db\BookMapper;
use OCA\BookLibrary\Service\CoverService;
use OCP\Files\IAppData;
use OCP\Files\NotFoundException;
use OCP\Files\SimpleFS\ISimpleFile;
use OCP\Files\SimpleFS\ISimpleFolder;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class CoverServiceTest extends TestCase {
	private BookMapper&MockObject $mapper;
	private ISimpleFolder&MockObject $folder;
	private CoverService $covers;

	protected function setUp(): void {
		parent::setUp();
		$this->mapper = $this->createMock(BookMapper::class);
		$this->folder = $this->createMock(ISimpleFolder::class);
		$appData = $this->createMock(IAppData::class);
		$appData->method('getFolder')->with('covers')->willReturn($this->folder);
		$this->covers = new CoverService($appData, $this->mapper);
	}

	public function testCoversOfBooksOtherUsersHaveAreKept(): void {
		// another user still has book 2 in their library
		$this->mapper->method('findUsedFolderIds')->with([1, 2, 3])->willReturn([2]);

		$deleted = [];
		$this->folder->method('getFile')->willReturnCallback(function (string $name) use (&$deleted) {
			if ($name === '3') {
				throw new NotFoundException(); // book without cover
			}
			$file = $this->createMock(ISimpleFile::class);
			$file->method('delete')->willReturnCallback(function () use (&$deleted, $name) {
				$deleted[] = $name;
			});
			return $file;
		});

		$this->covers->deleteUnused([1, 2, 3]);

		$this->assertSame(['1'], $deleted);
	}

	public function testNothingToDelete(): void {
		$this->mapper->method('findUsedFolderIds')->willReturn([5]);
		$this->folder->expects($this->never())->method('getFile');

		$this->covers->deleteUnused([5]);
	}

	public function testInvalidImageIsNotStored(): void {
		$this->folder->expects($this->never())->method('newFile');

		$this->assertFalse($this->covers->store(1, 'no image'));
	}

	public function testCoverIsScaledDown(): void {
		$stored = null;
		$this->folder->method('fileExists')->willReturn(false);
		$this->folder->method('newFile')->willReturnCallback(function (string $name, string $data) use (&$stored) {
			$stored = $data;
			return $this->createMock(ISimpleFile::class);
		});

		$this->assertTrue($this->covers->store(7, EpubBuilder::png(1000, 1500)));
		$size = getimagesizefromstring((string)$stored);
		$this->assertSame([400, 600], [$size[0], $size[1]]);
	}
}
