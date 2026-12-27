<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Ereader;

use OCA\BookLibrary\AppInfo\Application;
use OCA\BookLibrary\ResponseDefinitions;
use OCA\BookLibrary\Service\HistoryService;
use OCA\BookLibrary\Service\LibraryException;
use OCA\BookLibrary\Service\LibraryService;
use OCP\Config\IUserConfig;
use OCP\Defaults;
use OCP\IL10N;
use OCP\IUser;
use OCP\Mail\IMailer;
use OCP\Mail\Provider\Address;
use OCP\Mail\Provider\Attachment;
use OCP\Mail\Provider\IManager as IMailProviderManager;
use OCP\Mail\Provider\IMessageSend;
use OCP\Mail\Provider\IService;
use OCP\Security\ISecureRandom;
use OCP\Util;
use Psr\Log\LoggerInterface;

/**
 * Send books to the user's e-readers. Kindle and PocketBook give every
 * device an email address: an EPUB sent to it as attachment shows up on
 * the device, if it comes from an approved sender.
 *
 * The mail is sent with the mail settings of Nextcloud, from its sender
 * address, or from one of the user's accounts in the Mail app (through
 * the mail provider API of Nextcloud). E-readers approve the address of
 * their account without asking, so sending from it saves a step.
 *
 * The e-readers are stored per user, each with a type: "email" for now,
 * other ways to deliver a book (e.g. uploading it to a reader's cloud) can
 * be added as types later.
 *
 * @psalm-import-type BookLibraryEreader from ResponseDefinitions
 * @psalm-import-type BookLibraryEreaderSettings from ResponseDefinitions
 * @psalm-import-type BookLibraryEreaderSender from ResponseDefinitions
 */
class EreaderService {
	public const TYPE_EMAIL = 'email';
	private const CONFIG_KEY = 'ereaders';
	private const MAX_EREADERS = 10;
	private const NAME_MAX_LENGTH = 64;
	private const EMAIL_MAX_LENGTH = 255;
	/** id of the sender for the mail settings of Nextcloud */
	public const SENDER_NEXTCLOUD = '';
	/** the limit of Send to Kindle; mail servers may allow less */
	public const MAX_ATTACHMENT_SIZE = 50 * 1024 * 1024;

	public function __construct(
		private IUserConfig $userConfig,
		private IMailer $mailer,
		private IMailProviderManager $mailProviders,
		private LibraryService $library,
		private ISecureRandom $random,
		private Defaults $defaults,
		private IL10N $l10n,
		private LoggerInterface $logger,
		private HistoryService $history,
	) {
	}

	/**
	 * @return BookLibraryEreaderSettings
	 */
	public function getSettings(IUser $user): array {
		return [
			'ereaders' => $this->getEreaders($user),
			'sender' => $this->getSender(),
			'senders' => $this->getSenders($user),
		];
	}

	/**
	 * @return list<BookLibraryEreader>
	 */
	public function getEreaders(IUser $user): array {
		$stored = $this->userConfig->getValueArray($user->getUID(), Application::APP_ID, self::CONFIG_KEY);
		$ereaders = [];
		foreach ($stored as $ereader) {
			if (is_array($ereader) && is_string($ereader['id'] ?? null) && is_string($ereader['name'] ?? null) && is_string($ereader['email'] ?? null)) {
				$ereaders[] = [
					'id' => $ereader['id'],
					'type' => self::TYPE_EMAIL,
					'name' => $ereader['name'],
					'email' => $ereader['email'],
					'sender' => is_string($ereader['sender'] ?? null) ? $ereader['sender'] : self::SENDER_NEXTCLOUD,
				];
			}
		}
		return $ereaders;
	}

	/**
	 * Replace the user's e-readers. Entries with the id of an existing
	 * e-reader change it, entries without id are added.
	 *
	 * @param array<array-key, mixed> $ereaders list of {id?, name, email, sender?}
	 * @return list<BookLibraryEreader>
	 * @throws LibraryException if a value is invalid; nothing is changed then
	 */
	public function setEreaders(IUser $user, array $ereaders): array {
		if (count($ereaders) > self::MAX_EREADERS) {
			throw new LibraryException($this->l10n->t('You can add up to %d e-readers', [self::MAX_EREADERS]));
		}
		$existing = array_column($this->getEreaders($user), null, 'id');
		$senders = array_column($this->getSenders($user), null, 'id');
		$result = [];
		foreach ($ereaders as $ereader) {
			if (!is_array($ereader)) {
				throw new LibraryException($this->l10n->t('Invalid e-reader'));
			}
			$name = is_string($ereader['name'] ?? null) ? trim($ereader['name']) : '';
			$email = is_string($ereader['email'] ?? null) ? trim($ereader['email']) : '';
			if ($name === '' || mb_strlen($name) > self::NAME_MAX_LENGTH) {
				throw new LibraryException($this->l10n->t('Please enter a name of up to %d characters for the e-reader', [self::NAME_MAX_LENGTH]));
			}
			if (strlen($email) > self::EMAIL_MAX_LENGTH || !$this->mailer->validateMailAddress($email)) {
				throw new LibraryException($this->l10n->t('"%s" is not a valid email address', [$email]));
			}
			$sender = is_string($ereader['sender'] ?? null) ? $ereader['sender'] : self::SENDER_NEXTCLOUD;
			// a mail account that was removed in the meantime is kept: the
			// user gets an error when sending and can choose another one
			$unchanged = is_string($ereader['id'] ?? null) && ($existing[$ereader['id']]['sender'] ?? null) === $sender;
			if (!isset($senders[$sender]) && !$unchanged) {
				throw new LibraryException($this->l10n->t('Unknown sender for the e-reader'));
			}
			$id = is_string($ereader['id'] ?? null) && isset($existing[$ereader['id']])
				? $ereader['id']
				: $this->random->generate(12, ISecureRandom::CHAR_LOWER . ISecureRandom::CHAR_DIGITS);
			$result[] = ['id' => $id, 'type' => self::TYPE_EMAIL, 'name' => $name, 'email' => $email, 'sender' => $sender];
		}
		$this->userConfig->setValueArray($user->getUID(), Application::APP_ID, self::CONFIG_KEY, $result);
		return $result;
	}

	/**
	 * The address the mails are sent from, which the user has to add to
	 * the approved senders of their e-reader
	 */
	public function getSender(): string {
		return Util::getDefaultEmailAddress('no-reply');
	}

	/**
	 * Who the books can be sent from: the mail settings of Nextcloud, and
	 * the user's accounts in the Mail app that can send
	 *
	 * @return list<BookLibraryEreaderSender>
	 */
	public function getSenders(IUser $user): array {
		$senders = [[
			'id' => self::SENDER_NEXTCLOUD,
			'label' => $this->defaults->getName(),
			'address' => $this->getSender(),
		]];
		try {
			$services = $this->mailProviders->has() ? $this->mailProviders->services($user->getUID()) : [];
		} catch (\Throwable $e) {
			$this->logger->warning('Could not list the mail accounts of the user: ' . $e->getMessage(), ['exception' => $e]);
			$services = [];
		}
		foreach ($services as $providerId => $providerServices) {
			foreach ($providerServices as $serviceId => $service) {
				$address = $service->getPrimaryAddress()->getAddress();
				if ($service instanceof IMessageSend && $service->capable('MessageSend') && $address !== null) {
					$senders[] = [
						'id' => self::senderId((string)$providerId, (string)$serviceId),
						'label' => $service->getLabel(),
						'address' => $address,
					];
				}
			}
		}
		return $senders;
	}

	private static function senderId(string $providerId, string $serviceId): string {
		return rawurlencode($providerId) . '/' . rawurlencode($serviceId);
	}

	/**
	 * Send the EPUB of a book to an e-reader
	 *
	 * @return BookLibraryEreader the e-reader it was sent to
	 * @throws LibraryException if it can't be sent
	 */
	public function send(IUser $user, int $bookId, string $ereaderId): array {
		$ereader = null;
		foreach ($this->getEreaders($user) as $candidate) {
			if ($candidate['id'] === $ereaderId) {
				$ereader = $candidate;
			}
		}
		if ($ereader === null) {
			throw new LibraryException($this->l10n->t('E-reader not found'), 404);
		}
		$book = $this->library->getBook($user, $bookId);
		$epub = $this->library->getEpubFile($user, $bookId);
		if ($epub === null) {
			throw new LibraryException($this->l10n->t('Only books with an EPUB file can be sent to an e-reader'));
		}
		if ($epub->getSize() > self::MAX_ATTACHMENT_SIZE) {
			throw new LibraryException($this->l10n->t('The EPUB file is too large to send by email, the limit is %d MB', [self::MAX_ATTACHMENT_SIZE / 1024 / 1024]));
		}

		if ($ereader['sender'] !== self::SENDER_NEXTCLOUD) {
			$this->sendWithMailApp($user, $ereader, $book['title'], $epub->getContent(), $epub->getName());
			$this->history->record($user->getUID(), $bookId, HistoryService::SENT);
			return $ereader;
		}

		$message = $this->mailer->createMessage();
		$message->setTo([$ereader['email'] => $ereader['name']]);
		$message->setSubject($book['title']);
		$message->setPlainBody($this->l10n->t('"%1$s" sent from the Book library of %2$s.', [$book['title'], $this->defaults->getName()]));
		$message->attach($this->mailer->createAttachment($epub->getContent(), $epub->getName(), 'application/epub+zip'));
		// PocketBook asks unknown senders to confirm by mail; with the
		// user's address as reply-to that mail can reach the user
		$userEmail = $user->getEMailAddress();
		if ($userEmail !== null && $this->mailer->validateMailAddress($userEmail)) {
			$message->setReplyTo([$userEmail]);
		}
		try {
			$failed = $this->mailer->send($message);
		} catch (\Exception $e) {
			$this->logger->error('Could not send a book to an e-reader: ' . $e->getMessage(), ['exception' => $e]);
			throw new LibraryException($this->l10n->t('The mail could not be sent, please ask your administrator to check the mail settings'));
		}
		if ($failed !== []) {
			throw new LibraryException($this->l10n->t('The mail server refused the address %s', [$ereader['email']]));
		}
		$this->history->record($user->getUID(), $bookId, HistoryService::SENT);
		return $ereader;
	}

	/**
	 * Send from one of the user's accounts in the Mail app
	 *
	 * @param BookLibraryEreader $ereader
	 * @throws LibraryException
	 */
	private function sendWithMailApp(IUser $user, array $ereader, string $title, string $contents, string $fileName): void {
		$service = $this->findService($user, $ereader['sender']);
		if (!$service instanceof IMessageSend || !$service->capable('MessageSend')) {
			throw new LibraryException($this->l10n->t('The mail account to send from does not exist any more, please choose another one in the settings'));
		}
		$message = $service->initiateMessage();
		$message->setFrom($service->getPrimaryAddress());
		$message->setTo(new Address($ereader['email'], $ereader['name']));
		$message->setSubject($title);
		$message->setBodyPlain($this->l10n->t('"%1$s" sent from the Book library of %2$s.', [$title, $this->defaults->getName()]));
		$message->setAttachments(new Attachment($contents, $fileName, 'application/epub+zip', false));
		try {
			$service->sendMessage($message);
		} catch (\Throwable $e) {
			$this->logger->error('Could not send a book to an e-reader with the Mail app: ' . $e->getMessage(), ['exception' => $e]);
			throw new LibraryException($this->l10n->t('The mail could not be sent with your mail account, please check it in the Mail app'));
		}
	}

	private function findService(IUser $user, string $senderId): ?IService {
		$parts = explode('/', $senderId);
		if (count($parts) !== 2) {
			return null;
		}
		try {
			return $this->mailProviders->findServiceById($user->getUID(), rawurldecode($parts[1]), rawurldecode($parts[0]));
		} catch (\Throwable $e) {
			$this->logger->warning('Could not find the mail account to send from: ' . $e->getMessage(), ['exception' => $e]);
			return null;
		}
	}
}
