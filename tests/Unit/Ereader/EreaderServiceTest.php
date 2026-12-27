<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Tests\Unit\Ereader;

use OCA\BookLibrary\Ereader\EreaderService;
use OCA\BookLibrary\Service\HistoryService;
use OCA\BookLibrary\Service\LibraryException;
use OCA\BookLibrary\Service\LibraryService;
use OCP\Config\IUserConfig;
use OCP\Defaults;
use OCP\Files\File;
use OCP\IL10N;
use OCP\IUser;
use OCP\Mail\IAttachment;
use OCP\Mail\IMailer;
use OCP\Mail\IMessage;
use OCP\Mail\Provider\Address;
use OCP\Mail\Provider\Attachment;
use OCP\Mail\Provider\IManager as IMailProviderManager;
use OCP\Mail\Provider\IMessage as IProviderMessage;
use OCP\Mail\Provider\IMessageSend;
use OCP\Mail\Provider\IService;
use OCP\Security\ISecureRandom;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class EreaderServiceTest extends TestCase {
	private const KINDLE = ['id' => 'abc123', 'type' => 'email', 'name' => 'Kindle', 'email' => 'jane_42@kindle.com', 'sender' => ''];
	private const MAIL_ACCOUNT = 'mail-application/7';

	private IUserConfig&MockObject $userConfig;
	private IMailer&MockObject $mailer;
	private LibraryService&MockObject $library;
	private IMailProviderManager&MockObject $mailProviders;
	private IService&IMessageSend&MockObject $mailAccount;
	private IUser&MockObject $user;
	private EreaderService $service;
	private array $stored = [];

	protected function setUp(): void {
		parent::setUp();
		$this->userConfig = $this->createMock(IUserConfig::class);
		$this->userConfig->method('getValueArray')->willReturnCallback(fn () => $this->stored);
		$this->userConfig->method('setValueArray')->willReturnCallback(function (string $user, string $app, string $key, array $value): bool {
			$this->stored = $value;
			return true;
		});
		$this->mailer = $this->createMock(IMailer::class);
		$this->mailer->method('validateMailAddress')->willReturnCallback(fn (string $email) => filter_var($email, FILTER_VALIDATE_EMAIL) !== false);
		$this->library = $this->createMock(LibraryService::class);
		$this->mailAccount = $this->createMockForIntersectionOfInterfaces([IService::class, IMessageSend::class]);
		$this->mailAccount->method('capable')->with('MessageSend')->willReturn(true);
		$this->mailAccount->method('getLabel')->willReturn('Private');
		$this->mailAccount->method('getPrimaryAddress')->willReturn(new Address('jane@example.org', 'Jane'));
		$this->mailProviders = $this->createMock(IMailProviderManager::class);
		$this->mailProviders->method('has')->willReturn(true);
		$this->mailProviders->method('services')->with('jane')->willReturn(['mail-application' => ['7' => $this->mailAccount]]);
		$this->mailProviders->method('findServiceById')->willReturnCallback(fn (string $user, string $service, ?string $provider) => $provider === 'mail-application' && $service === '7' ? $this->mailAccount : null);
		$random = $this->createMock(ISecureRandom::class);
		$random->method('generate')->willReturn('newid0000001');
		$defaults = $this->createMock(Defaults::class);
		$defaults->method('getName')->willReturn('Nextcloud');
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(fn (string $text, array $params = []) => vsprintf($text, $params));
		$this->user = $this->createMock(IUser::class);
		$this->user->method('getUID')->willReturn('jane');
		$this->user->method('getEMailAddress')->willReturn('jane@example.com');
		$this->service = new EreaderService($this->userConfig, $this->mailer, $this->mailProviders, $this->library, $random, $defaults, $l10n, $this->createMock(LoggerInterface::class), $this->createMock(HistoryService::class));
	}

	private function epub(int $size = 1000): File&MockObject {
		$file = $this->createMock(File::class);
		$file->method('getSize')->willReturn($size);
		$file->method('getName')->willReturn('emma.epub');
		$file->method('getContent')->willReturn('EPUB');
		return $file;
	}

	public function testEreadersAreAddedAndChanged(): void {
		$this->stored = [self::KINDLE];

		$result = $this->service->setEreaders($this->user, [
			['id' => 'abc123', 'name' => ' My Kindle ', 'email' => 'jane_42@kindle.com'],
			['name' => 'PocketBook', 'email' => ' jane@pbsync.com ', 'sender' => self::MAIL_ACCOUNT],
			// an unknown id is a new e-reader
			['id' => 'forged', 'name' => 'Other', 'email' => 'other@pbsync.com'],
		]);

		$this->assertSame([
			['id' => 'abc123', 'type' => 'email', 'name' => 'My Kindle', 'email' => 'jane_42@kindle.com', 'sender' => ''],
			['id' => 'newid0000001', 'type' => 'email', 'name' => 'PocketBook', 'email' => 'jane@pbsync.com', 'sender' => self::MAIL_ACCOUNT],
			['id' => 'newid0000001', 'type' => 'email', 'name' => 'Other', 'email' => 'other@pbsync.com', 'sender' => ''],
		], $result);
		$this->assertSame($result, $this->service->getEreaders($this->user));
	}

	public function testAnInvalidAddressChangesNothing(): void {
		$this->stored = [self::KINDLE];

		try {
			$this->service->setEreaders($this->user, [['name' => 'Kindle', 'email' => 'no address']]);
			$this->fail('The invalid address was accepted');
		} catch (LibraryException $e) {
			$this->assertSame('"no address" is not a valid email address', $e->getMessage());
		}
		$this->assertSame([self::KINDLE], $this->stored);
	}

	public function testTheSendersAreNextcloudAndTheMailAccounts(): void {
		$senders = $this->service->getSenders($this->user);

		$this->assertSame(['', self::MAIL_ACCOUNT], array_column($senders, 'id'));
		$this->assertSame(['Nextcloud', 'Private'], array_column($senders, 'label'));
		$this->assertSame('jane@example.org', $senders[1]['address']);
	}

	public function testAnUnknownSenderIsRejected(): void {
		$this->expectException(LibraryException::class);
		$this->expectExceptionMessage('Unknown sender for the e-reader');
		$this->service->setEreaders($this->user, [['name' => 'PocketBook', 'email' => 'jane@pbsync.com', 'sender' => 'mail-application/99']]);
	}

	public function testTheEpubIsSentWithTheMailApp(): void {
		$pocketbook = ['id' => 'pb1', 'type' => 'email', 'name' => 'PocketBook', 'email' => 'jane@pbsync.com', 'sender' => self::MAIL_ACCOUNT];
		$this->stored = [$pocketbook];
		$this->library->method('getBook')->willReturn(['title' => 'Emma']);
		$this->library->method('getEpubFile')->willReturn($this->epub());
		$message = $this->createMock(IProviderMessage::class);
		$message->expects($this->once())->method('setFrom')->with(new Address('jane@example.org', 'Jane'));
		$message->expects($this->once())->method('setTo')->with(new Address('jane@pbsync.com', 'PocketBook'));
		$message->expects($this->once())->method('setAttachments')->with(new Attachment('EPUB', 'emma.epub', 'application/epub+zip', false));
		$this->mailAccount->method('initiateMessage')->willReturn($message);
		$this->mailAccount->expects($this->once())->method('sendMessage')->with($message);
		$this->mailer->expects($this->never())->method('send');

		$this->assertSame($pocketbook, $this->service->send($this->user, 7, 'pb1'));
	}

	public function testARemovedMailAccountIsReported(): void {
		$this->stored = [['id' => 'pb1', 'type' => 'email', 'name' => 'PocketBook', 'email' => 'jane@pbsync.com', 'sender' => 'mail-application/99']];
		$this->library->method('getBook')->willReturn(['title' => 'Emma']);
		$this->library->method('getEpubFile')->willReturn($this->epub());

		$this->expectException(LibraryException::class);
		$this->expectExceptionMessage('The mail account to send from does not exist any more, please choose another one in the settings');
		$this->service->send($this->user, 7, 'pb1');
	}

	public function testANameIsRequired(): void {
		$this->expectException(LibraryException::class);
		$this->service->setEreaders($this->user, [['name' => '  ', 'email' => 'jane@kindle.com']]);
	}

	public function testTheEpubIsSentAsAttachment(): void {
		$this->stored = [self::KINDLE];
		$this->library->method('getBook')->willReturn(['title' => 'Emma']);
		$this->library->method('getEpubFile')->with($this->user, 7)->willReturn($this->epub());
		$attachment = $this->createMock(IAttachment::class);
		$this->mailer->expects($this->once())->method('createAttachment')->with('EPUB', 'emma.epub', 'application/epub+zip')->willReturn($attachment);
		$message = $this->createMock(IMessage::class);
		$message->expects($this->once())->method('setTo')->with(['jane_42@kindle.com' => 'Kindle']);
		$message->expects($this->once())->method('setReplyTo')->with(['jane@example.com']);
		$message->expects($this->once())->method('setSubject')->with('Emma');
		$message->expects($this->once())->method('attach')->with($attachment);
		$this->mailer->method('createMessage')->willReturn($message);
		$this->mailer->expects($this->once())->method('send')->with($message)->willReturn([]);

		$this->assertSame(self::KINDLE, $this->service->send($this->user, 7, 'abc123'));
	}

	public function testPaperBooksCantBeSent(): void {
		$this->stored = [self::KINDLE];
		$this->library->method('getBook')->willReturn(['title' => 'Emma']);
		$this->library->method('getEpubFile')->willReturn(null);
		$this->mailer->expects($this->never())->method('send');

		$this->expectException(LibraryException::class);
		$this->expectExceptionMessage('Only books with an EPUB file can be sent to an e-reader');
		$this->service->send($this->user, 7, 'abc123');
	}

	public function testLargeFilesAreNotSent(): void {
		$this->stored = [self::KINDLE];
		$this->library->method('getBook')->willReturn(['title' => 'Emma']);
		$this->library->method('getEpubFile')->willReturn($this->epub(EreaderService::MAX_ATTACHMENT_SIZE + 1));
		$this->mailer->expects($this->never())->method('send');

		$this->expectException(LibraryException::class);
		$this->expectExceptionMessage('The EPUB file is too large to send by email, the limit is 50 MB');
		$this->service->send($this->user, 7, 'abc123');
	}

	public function testAFailingMailServerIsReported(): void {
		$this->stored = [self::KINDLE];
		$this->library->method('getBook')->willReturn(['title' => 'Emma']);
		$this->library->method('getEpubFile')->willReturn($this->epub());
		$this->mailer->method('createMessage')->willReturn($this->createMock(IMessage::class));
		$this->mailer->method('createAttachment')->willReturn($this->createMock(IAttachment::class));
		$this->mailer->method('send')->willThrowException(new \RuntimeException('Connection refused'));

		$this->expectException(LibraryException::class);
		$this->expectExceptionMessage('The mail could not be sent, please ask your administrator to check the mail settings');
		$this->service->send($this->user, 7, 'abc123');
	}

	public function testAnUnknownEreaderIsRejected(): void {
		$this->stored = [self::KINDLE];
		$this->mailer->expects($this->never())->method('send');

		$this->expectException(LibraryException::class);
		$this->service->send($this->user, 7, 'unknown');
	}
}
