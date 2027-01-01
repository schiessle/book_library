<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Notification;

use OCA\BookLibrary\AppInfo\Application;
use OCP\IURLGenerator;
use OCP\IUserManager;
use OCP\L10N\IFactory;
use OCP\Notification\INotification;
use OCP\Notification\INotifier;
use OCP\Notification\UnknownNotificationException;

/**
 * The notifications about books shared with the user, see
 * ShareNotifications
 */
class Notifier implements INotifier {
	/** the owner stopped sharing the book or deleted it, the book stays without EPUB file */
	public const SHARE_ENDED = 'share_ended';
	/** the shared EPUB could not be put into the library, it is where the share put it */
	public const NOT_RECEIVED = 'not_received';

	public function __construct(
		private IFactory $l10nFactory,
		private IUserManager $userManager,
		private IURLGenerator $urlGenerator,
	) {
	}

	#[\Override]
	public function getID(): string {
		return Application::APP_ID;
	}

	#[\Override]
	public function getName(): string {
		return $this->l10nFactory->get(Application::APP_ID)->t('Book library');
	}

	#[\Override]
	public function prepare(INotification $notification, string $languageCode): INotification {
		if ($notification->getApp() !== Application::APP_ID) {
			throw new UnknownNotificationException();
		}
		$l = $this->l10nFactory->get(Application::APP_ID, $languageCode);
		$params = $notification->getSubjectParameters();
		$owner = (string)($params['owner'] ?? '');
		$title = (string)($params['title'] ?? '');
		$richParams = [
			'user' => [
				'type' => 'user',
				'id' => $owner,
				'name' => $this->userManager->getDisplayName($owner) ?? $owner,
			],
			'book' => [
				'type' => 'highlight',
				'id' => (string)($params['book'] ?? $title),
				'name' => $title,
			],
		];
		$notification->setIcon($this->urlGenerator->getAbsoluteURL($this->urlGenerator->imagePath(Application::APP_ID, 'app-dark.svg')));

		switch ($notification->getSubject()) {
			case self::SHARE_ENDED:
				$notification->setRichSubject($l->t('{user} stopped sharing {book} with you'), $richParams)
					->setParsedMessage($l->t('The book stays in your library, without the EPUB file.'));
				$book = $params['book'] ?? null;
				$notification->setLink($this->urlGenerator->linkToRouteAbsolute(Application::APP_ID . '.page.index')
					. (is_int($book) ? '#/?book=' . $book : ''));
				return $notification;
			case self::NOT_RECEIVED:
				$notification->setRichSubject($l->t('{user} shared {book} with you, but it could not be added to your library'), $richParams)
					->setParsedMessage($l->t('The EPUB file is in your files. This happens for example if your library is in a shared folder.'));
				$file = $params['file'] ?? null;
				if (is_int($file)) {
					$notification->setLink($this->urlGenerator->linkToRouteAbsolute('files.viewcontroller.showFile', ['fileid' => $file]));
				}
				return $notification;
			default:
				throw new UnknownNotificationException();
		}
	}
}
