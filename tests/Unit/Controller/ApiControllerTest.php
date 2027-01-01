<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Tests\Unit\Controller;

use OCA\BookLibrary\Controller\ApiController;
use OCA\BookLibrary\Service\DuplicateBookException;
use OCA\BookLibrary\Service\LibraryException;
use OCA\BookLibrary\Service\LibraryService;
use OCA\BookLibrary\Service\ShareService;
use OCP\AppFramework\Http;
use OCP\Files\NotPermittedException;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use OCP\Lock\LockedException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class ApiControllerTest extends TestCase {
	private IRequest&MockObject $request;
	private LibraryService&MockObject $library;
	private LoggerInterface&MockObject $logger;
	private IUser&MockObject $user;
	private ApiController $controller;

	protected function setUp(): void {
		parent::setUp();
		$this->request = $this->createMock(IRequest::class);
		$this->library = $this->createMock(LibraryService::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->user = $this->createMock(IUser::class);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($this->user);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$this->controller = new ApiController($this->request, $session, $this->library, $this->createMock(ShareService::class), $l10n, $this->logger);
	}

	public function testOnlyKnownFieldsArePassedOn(): void {
		$this->request->method('getParams')->willReturn([
			'id' => 5, 'title' => 'New title', 'rating' => 3, 'userId' => 'bob', 'fileId' => 99,
		]);
		$this->library->expects($this->once())
			->method('updateBook')
			->with($this->user, 5, ['title' => 'New title', 'rating' => 3])
			->willReturn(['id' => 5]);

		$response = $this->controller->updateBook(5);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
	}

	public static function exceptions(): array {
		return [
			'not found' => [new LibraryException('Book not found', Http::STATUS_NOT_FOUND), Http::STATUS_NOT_FOUND, 'Book not found'],
			'invalid' => [new LibraryException('Invalid shelf name'), Http::STATUS_BAD_REQUEST, 'Invalid shelf name'],
			'locked' => [new LockedException('/alice/files/books'), Http::STATUS_LOCKED, 'The file is currently in use, please try again'],
			'not permitted' => [new NotPermittedException('read only'), Http::STATUS_FORBIDDEN, 'You do not have permission to change this'],
		];
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('exceptions')]
	public function testErrorsAreShownToTheUser(\Exception $exception, int $status, string $message): void {
		$this->library->method('getBook')->willThrowException($exception);

		$response = $this->controller->getBook(1);

		$this->assertSame($status, $response->getStatus());
		$this->assertSame(['message' => $message], $response->getData());
	}

	public function testUnexpectedErrorsAreLoggedButNotShown(): void {
		$this->library->method('getBook')->willThrowException(new \RuntimeException('SQL details'));
		$this->logger->expects($this->once())->method('error');

		$response = $this->controller->getBook(1);

		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		$this->assertSame(['message' => 'Something went wrong'], $response->getData());
	}

	public function testUploadWithoutFile(): void {
		$this->request->method('getUploadedFile')->with('book')->willReturn(null);
		$this->library->expects($this->never())->method('importBook');

		$response = $this->controller->upload();

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['message' => 'No file was uploaded'], $response->getData());
	}

	public function testAnUploadedDuplicateIsNotAddedButReturned(): void {
		$this->request->method('getUploadedFile')->with('book')->willReturn(['tmp_name' => '/tmp/x', 'name' => 'emma.epub', 'error' => UPLOAD_ERR_OK]);
		$book = ['id' => 7, 'title' => 'Emma'];
		$this->library->expects($this->once())->method('importBook')
			->with($this->user, '/tmp/x', 'emma.epub', null, false)
			->willThrowException(new DuplicateBookException('"Emma" is already in your library', $book));

		$response = $this->controller->upload();

		$this->assertSame(Http::STATUS_CONFLICT, $response->getStatus());
		$this->assertSame(['message' => '"Emma" is already in your library', 'book' => $book], $response->getData());
	}
}
