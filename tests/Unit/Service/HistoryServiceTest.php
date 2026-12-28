<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Tests\Unit\Service;

use OCA\BookLibrary\Db\Book;
use OCA\BookLibrary\Db\HistoryEvent;
use OCA\BookLibrary\Db\HistoryEventMapper;
use OCA\BookLibrary\Service\HistoryService;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class HistoryServiceTest extends TestCase {
	private const NOW = 1800000000;

	private HistoryEventMapper&MockObject $mapper;
	private LoggerInterface&MockObject $logger;
	private HistoryService $service;
	/** @var list<HistoryEvent> */
	private array $inserted = [];

	protected function setUp(): void {
		parent::setUp();
		$this->mapper = $this->createMock(HistoryEventMapper::class);
		$this->mapper->method('insert')->willReturnCallback(fn (HistoryEvent $event) => $this->inserted[] = $event);
		$timeFactory = $this->createMock(ITimeFactory::class);
		$timeFactory->method('getTime')->willReturn(self::NOW);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->service = new HistoryService($this->mapper, $timeFactory, $this->logger);
	}

	public function testAnEventKnowsWhenItHappenedAndWhenItWasRecorded(): void {
		$this->service->record('alice', 42, HistoryService::FINISHED, ['title' => 'Émile'], 1700000000);
		$this->service->record('alice', 42, HistoryService::SENT);

		$this->assertCount(2, $this->inserted);
		[$finished, $sent] = $this->inserted;
		$this->assertSame('alice', $finished->getUserId());
		$this->assertSame(42, $finished->getFolderId());
		$this->assertSame('finished', $finished->getType());
		$this->assertSame(1700000000, $finished->getOccurredAt());
		$this->assertSame(self::NOW, $finished->getRecordedAt());
		$this->assertSame('{"title":"Émile"}', $finished->getData());
		$this->assertSame(['title' => 'Émile'], $finished->getDataArray());
		$this->assertSame(self::NOW, $sent->getOccurredAt());
		$this->assertNull($sent->getData());
	}

	public function testNotesAreRecordedOnceADay(): void {
		$this->mapper->expects($this->exactly(2))->method('hasEventSince')
			->with('alice', 42, $this->anything(), self::NOW - 86400)
			->willReturnOnConsecutiveCalls(true, false);

		$this->service->record('alice', 42, HistoryService::NOTES);
		$this->service->record('alice', 42, HistoryService::HIGHLIGHTS);
		$this->service->record('alice', 42, HistoryService::RATED, ['rating' => 3]);

		$this->assertSame(['highlights', 'rated'], array_map(fn (HistoryEvent $e) => $e->getType(), $this->inserted));
	}

	public function testAFailureDoesNotStopTheAction(): void {
		$mapper = $this->createMock(HistoryEventMapper::class);
		$mapper->method('insert')->willThrowException(new \RuntimeException('database gone'));
		$this->logger->expects($this->once())->method('warning');
		$service = new HistoryService($mapper, $this->createMock(ITimeFactory::class), $this->logger);

		$service->record('alice', 42, HistoryService::ADDED);
	}

	public function testSnapshot(): void {
		$book = new Book();
		$book->setTitle('Emma');
		$book->setAuthorList([['name' => 'Jane Austen', 'sortName' => 'Austen, Jane']]);
		$book->setPublished('1815');

		$this->assertSame([
			'title' => 'Emma',
			'authors' => ['Jane Austen'],
			'formats' => ['paper'],
			'published' => '1815',
		], HistoryService::snapshot($book));

		$book->setFileId(7);
		$book->setLanguage('en');
		$this->assertSame(['ebook'], HistoryService::snapshot($book)['formats']);
		$this->assertSame('en', HistoryService::snapshot($book)['language']);
	}
}
