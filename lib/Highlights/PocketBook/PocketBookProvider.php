<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Highlights\PocketBook;

use OCA\BookLibrary\AppInfo\Application;
use OCA\BookLibrary\Highlights\Highlight;
use OCA\BookLibrary\Highlights\HighlightProviderException;
use OCA\BookLibrary\Highlights\IHighlightProvider;
use OCA\BookLibrary\Highlights\RemoteBook;
use OCA\BookLibrary\Highlights\SettingField;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Config\IUserConfig;
use OCP\IL10N;
use Psr\Log\LoggerInterface;

/**
 * The highlights made on a PocketBook e-reader or in the PocketBook app,
 * synchronized to the PocketBook cloud. The password is only used to log
 * in; the access and refresh tokens are stored, encrypted.
 */
class PocketBookProvider implements IHighlightProvider {
	private const KEY_ACCOUNT = 'pocketbook_account';
	private const KEY_SHOP = 'pocketbook_shop';
	private const KEY_ACCESS_TOKEN = 'pocketbook_access_token';
	private const KEY_REFRESH_TOKEN = 'pocketbook_refresh_token';
	private const KEY_EXPIRES = 'pocketbook_expires';
	/** renew the access token this long before it expires */
	private const EXPIRY_MARGIN = 300;

	public function __construct(
		private PocketBookClient $client,
		private IUserConfig $userConfig,
		private ITimeFactory $timeFactory,
		private IL10N $l10n,
		private LoggerInterface $logger,
	) {
	}

	#[\Override]
	public function getId(): string {
		return 'pocketbook';
	}

	#[\Override]
	public function getName(): string {
		return 'PocketBook';
	}

	#[\Override]
	public function getSettingFields(): array {
		return [
			new SettingField('email', $this->l10n->t('Email address'), SettingField::TYPE_EMAIL, true,
				$this->l10n->t('The email address of your PocketBook cloud account')),
			new SettingField('password', $this->l10n->t('Password'), SettingField::TYPE_PASSWORD, true,
				$this->l10n->t('Only used to log in, it is not stored')),
			new SettingField('shop', $this->l10n->t('Book store'), SettingField::TYPE_TEXT, false,
				$this->l10n->t('Only needed if your account belongs to several book stores: a part of the name of the store')),
		];
	}

	#[\Override]
	public function connect(string $userId, array $values): void {
		$email = trim($values['email'] ?? '');
		$password = $values['password'] ?? '';
		$shopFilter = mb_strtolower(trim($values['shop'] ?? ''));
		if ($email === '' || $password === '') {
			throw new HighlightProviderException($this->l10n->t('Please enter your email address and password'));
		}

		try {
			$shops = $this->client->shops($email);
		} catch (PocketBookException $e) {
			throw $this->failure($e);
		}
		if ($shopFilter !== '') {
			$shops = array_values(array_filter($shops, fn (array $shop) => str_contains(mb_strtolower($shop['name']), $shopFilter)));
		}
		if ($shops === []) {
			throw new HighlightProviderException($shopFilter === ''
				? $this->l10n->t('There is no PocketBook cloud account with this email address')
				: $this->l10n->t('Your PocketBook cloud account belongs to no book store with this name'));
		}

		foreach ($shops as $shop) {
			try {
				$tokens = $this->client->login($shop, $email, $password);
			} catch (PocketBookException $e) {
				if ($e->getCode() === 0 || $e->getCode() >= 500) {
					throw $this->failure($e);
				}
				continue; // wrong password, or the account is at another store
			}
			$this->userConfig->setValueString($userId, Application::APP_ID, self::KEY_ACCOUNT, $email);
			$this->userConfig->setValueString($userId, Application::APP_ID, self::KEY_SHOP, $shop['name']);
			$this->storeTokens($userId, $tokens);
			return;
		}
		throw new HighlightProviderException($this->l10n->t('Could not log in to the PocketBook cloud, please check your email address and password'));
	}

	#[\Override]
	public function disconnect(string $userId): void {
		foreach ([self::KEY_ACCOUNT, self::KEY_SHOP, self::KEY_ACCESS_TOKEN, self::KEY_REFRESH_TOKEN, self::KEY_EXPIRES] as $key) {
			$this->userConfig->deleteUserConfig($userId, Application::APP_ID, $key);
		}
	}

	#[\Override]
	public function getAccount(string $userId): ?string {
		if ($this->userConfig->getValueString($userId, Application::APP_ID, self::KEY_REFRESH_TOKEN) === '') {
			return null;
		}
		$account = $this->userConfig->getValueString($userId, Application::APP_ID, self::KEY_ACCOUNT);
		$shop = $this->userConfig->getValueString($userId, Application::APP_ID, self::KEY_SHOP);
		return $shop === '' ? $account : $account . ' (' . $shop . ')';
	}

	#[\Override]
	public function listBooks(string $userId): array {
		$token = $this->accessToken($userId);
		try {
			$items = $this->client->books($token);
		} catch (PocketBookException $e) {
			throw $this->failure($e);
		}
		$books = [];
		foreach ($items as $item) {
			$book = $this->remoteBook($item);
			if ($book !== null) {
				$books[] = $book;
			}
		}
		return $books;
	}

	#[\Override]
	public function getHighlights(string $userId, string $bookId, array $importedIds = []): array {
		$token = $this->accessToken($userId);
		$known = array_flip($importedIds);
		$highlights = [];
		try {
			foreach ($this->client->noteIds($token, $bookId) as $uuid) {
				if (isset($known[$uuid])) {
					continue;
				}
				$highlight = $this->highlight($this->client->note($token, $bookId, $uuid), $uuid);
				if ($highlight !== null) {
					$highlights[] = $highlight;
				}
			}
		} catch (PocketBookException $e) {
			throw $this->failure($e);
		}
		return $highlights;
	}

	/**
	 * @param array<mixed> $item a book of the books listing
	 */
	private function remoteBook(array $item): ?RemoteBook {
		$hash = $item['fast_hash'] ?? null;
		if (!is_string($hash) || $hash === '') {
			return null;
		}
		$metadata = is_array($item['metadata'] ?? null) ? $item['metadata'] : [];
		$title = self::string($metadata['title'] ?? null) ?? self::string($item['title'] ?? null) ?? self::string($item['name'] ?? null) ?? $hash;
		$authors = self::string($metadata['authors'] ?? null);
		$md5 = self::string($item['md5_hash'] ?? null);
		if ($md5 !== null) {
			// base64 of the binary hash
			$binary = base64_decode($md5, true);
			$md5 = $binary !== false && strlen($binary) === 16 ? bin2hex($binary) : null;
		}
		return new RemoteBook(
			$hash,
			$title,
			$authors === null ? [] : array_values(array_filter(array_map('trim', explode(',', $authors)), fn (string $name) => $name !== '')),
			self::string($metadata['isbn'] ?? null),
			$md5,
			self::string($item['name'] ?? null),
			is_numeric($item['bytes'] ?? null) ? (int)$item['bytes'] : null,
		);
	}

	/**
	 * @param array<mixed> $note
	 */
	private function highlight(array $note, string $uuid): ?Highlight {
		$quotation = is_array($note['quotation'] ?? null) ? $note['quotation'] : [];
		$mark = is_array($note['mark'] ?? null) ? $note['mark'] : [];
		$text = self::string($quotation['text'] ?? null) ?? '';
		$comment = is_array($note['note'] ?? null) ? self::string($note['note']['text'] ?? null) : null;
		if (trim($text) === '' && ($comment === null || trim($comment) === '')) {
			return null; // a bookmark
		}
		$created = $mark['created'] ?? null;
		if (!is_int($created)) {
			$updated = self::string($quotation['updated'] ?? null);
			$created = $updated === null ? null : (strtotime($updated) ?: null);
		}
		$color = is_array($note['color'] ?? null) ? self::string($note['color']['value'] ?? null) : null;
		$begin = self::string($quotation['begin'] ?? null) ?? self::string($mark['anchor'] ?? null);
		$page = self::page($begin);
		$endPage = self::page(self::string($quotation['end'] ?? null));
		return new Highlight(
			$uuid,
			$text,
			$comment,
			$begin,
			$created,
			$color,
			$page ?? $endPage,
			$page !== null && $endPage !== null && $endPage > $page ? $endPage : null,
		);
	}

	/**
	 * The page from a position of the PocketBook reader, like
	 * "pbr:/page?page=56&offs=522#epubcfi(/6/48!/4/4/1)"
	 */
	private static function page(?string $position): ?int {
		if ($position === null || preg_match('/[?&]page=(\d+)/', $position, $match) !== 1) {
			return null;
		}
		$page = (int)$match[1];
		return $page > 0 ? $page : null;
	}

	/**
	 * A valid access token, renewed if it expired
	 *
	 * @throws HighlightProviderException if no account is connected or the login expired
	 */
	private function accessToken(string $userId): string {
		$refreshToken = $this->userConfig->getValueString($userId, Application::APP_ID, self::KEY_REFRESH_TOKEN);
		if ($refreshToken === '') {
			throw new HighlightProviderException($this->l10n->t('Please connect your PocketBook cloud account in the settings first'));
		}
		$accessToken = $this->userConfig->getValueString($userId, Application::APP_ID, self::KEY_ACCESS_TOKEN);
		$expires = $this->userConfig->getValueInt($userId, Application::APP_ID, self::KEY_EXPIRES);
		if ($accessToken !== '' && $expires > $this->timeFactory->getTime() + self::EXPIRY_MARGIN) {
			return $accessToken;
		}
		try {
			$tokens = $this->client->renew($accessToken, $refreshToken);
		} catch (PocketBookException $e) {
			if ($e->getCode() === 0 || $e->getCode() >= 500) {
				throw $this->failure($e);
			}
			$this->logger->info('The login to the PocketBook cloud expired: ' . $e->getMessage());
			$this->disconnect($userId);
			throw new HighlightProviderException($this->l10n->t('The login to the PocketBook cloud expired, please connect your account again in the settings'));
		}
		$this->storeTokens($userId, $tokens);
		return $tokens['accessToken'];
	}

	/**
	 * @param array{accessToken: string, refreshToken: string, expiresIn: int} $tokens
	 */
	private function storeTokens(string $userId, array $tokens): void {
		$this->userConfig->setValueString($userId, Application::APP_ID, self::KEY_ACCESS_TOKEN, $tokens['accessToken'], flags: IUserConfig::FLAG_SENSITIVE);
		$this->userConfig->setValueString($userId, Application::APP_ID, self::KEY_REFRESH_TOKEN, $tokens['refreshToken'], flags: IUserConfig::FLAG_SENSITIVE);
		$this->userConfig->setValueInt($userId, Application::APP_ID, self::KEY_EXPIRES, $this->timeFactory->getTime() + $tokens['expiresIn']);
	}

	private function failure(PocketBookException $e): HighlightProviderException {
		$this->logger->warning($e->getMessage(), ['exception' => $e]);
		return new HighlightProviderException(match ($e->getCode()) {
			401, 403 => $this->l10n->t('The PocketBook cloud refused the request, please connect your account again in the settings'),
			429 => $this->l10n->t('The PocketBook cloud got too many requests, please try again later'),
			default => $this->l10n->t('The PocketBook cloud is not available, please try again later'),
		});
	}

	private static function string(mixed $value): ?string {
		return is_string($value) && trim($value) !== '' ? $value : null;
	}
}
