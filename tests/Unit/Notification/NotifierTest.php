<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Tests\Unit\Notification;

use OCA\BookLibrary\Notification\Notifier;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUserManager;
use OCP\L10N\IFactory;
use OCP\Notification\INotification;
use OCP\Notification\UnknownNotificationException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class NotifierTest extends TestCase {
	private Notifier $notifier;

	protected function setUp(): void {
		parent::setUp();
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$factory = $this->createMock(IFactory::class);
		$factory->method('get')->willReturn($l10n);
		$userManager = $this->createMock(IUserManager::class);
		$userManager->method('getDisplayName')->willReturnMap([['bob', 'Bob Builder']]);
		$urlGenerator = $this->createMock(IURLGenerator::class);
		$urlGenerator->method('linkToRouteAbsolute')->willReturnCallback(
			fn (string $route, array $params = []) => 'https://cloud/' . $route . ($params === [] ? '' : '/' . implode('/', $params)),
		);
		$urlGenerator->method('getAbsoluteURL')->willReturnArgument(0);
		$this->notifier = new Notifier($factory, $userManager, $urlGenerator);
	}

	/**
	 * @param array<string, mixed> $params
	 */
	private function notification(string $app, string $subject, array $params): INotification&MockObject {
		$notification = $this->createMock(INotification::class);
		$notification->method('getApp')->willReturn($app);
		$notification->method('getSubject')->willReturn($subject);
		$notification->method('getSubjectParameters')->willReturn($params);
		foreach (['setIcon', 'setRichSubject', 'setParsedMessage', 'setLink'] as $setter) {
			$notification->method($setter)->willReturnSelf();
		}
		return $notification;
	}

	public function testTheOwnerStoppedSharing(): void {
		$notification = $this->notification('book_library', 'share_ended', ['owner' => 'bob', 'title' => 'Emma', 'book' => 12]);
		$notification->expects($this->once())->method('setRichSubject')->with('{user} stopped sharing {book} with you', [
			'user' => ['type' => 'user', 'id' => 'bob', 'name' => 'Bob Builder'],
			'book' => ['type' => 'highlight', 'id' => '12', 'name' => 'Emma'],
		]);
		$notification->expects($this->once())->method('setLink')->with('https://cloud/book_library.page.index#/?book=12');

		$this->notifier->prepare($notification, 'en');
	}

	public function testTheEpubCouldNotBePutIntoTheLibrary(): void {
		$notification = $this->notification('book_library', 'not_received', ['owner' => 'bob', 'title' => 'Emma', 'file' => 34]);
		$notification->expects($this->once())->method('setRichSubject')->with('{user} shared {book} with you, but it could not be added to your library');
		$notification->expects($this->once())->method('setLink')->with('https://cloud/files.viewcontroller.showFile/34');

		$this->notifier->prepare($notification, 'en');
	}

	public function testNotificationsOfOtherAppsAreLeftAlone(): void {
		$this->expectException(UnknownNotificationException::class);
		$this->notifier->prepare($this->notification('files_sharing', 'share_ended', []), 'en');
	}

	public function testUnknownSubjectsAreRejected(): void {
		$this->expectException(UnknownNotificationException::class);
		$this->notifier->prepare($this->notification('book_library', 'something', []), 'en');
	}
}
