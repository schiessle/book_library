<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Highlights\PocketBook;

use OCA\BookLibrary\Lookup\HttpFetcher;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use OCP\IConfig;

/**
 * The API of the PocketBook cloud (cloud.pocketbook.digital). It is not
 * documented; what is known comes from the Obsidian plugin "PocketBook
 * Cloud Highlight Importer" by Lena Brüder, which watched the requests of
 * the PocketBook web reader.
 *
 * @see https://github.com/lenalebt/obsidian-pocketbook-cloud-highlight-importer
 */
class PocketBookClient {
	private const BASE_URL = 'https://cloud.pocketbook.digital/api/v1.0/';
	// The PocketBook web reader logs in with these, they are public
	private const CLIENT_ID = 'qNAx1RDb';
	private const CLIENT_SECRET = 'K3YYSjCgDJNoWKdGVOyO1mrROp3MMZqqRNXNXTmh';
	private const TIMEOUT = 15;
	private const PAGE_SIZE = 200;
	/** most books and notes fetched, to not run forever */
	private const MAX_ITEMS = 5000;

	public function __construct(
		private IClientService $clientService,
		private IConfig $config,
	) {
	}

	/**
	 * The book stores the account belongs to. A PocketBook account is an
	 * account at a book store, the same email address can have accounts at
	 * several stores.
	 *
	 * @return list<array{alias: string, name: string, shopId: string}>
	 */
	public function shops(string $username): array {
		$data = $this->json($this->request('GET', 'auth/login', [
			'query' => [
				'username' => $username,
				'client_id' => self::CLIENT_ID,
				'client_secret' => self::CLIENT_SECRET,
				'language' => 'en',
			],
		]));
		$shops = [];
		foreach (is_array($data['providers'] ?? null) ? $data['providers'] : [] as $provider) {
			if (is_array($provider) && is_string($provider['alias'] ?? null) && isset($provider['shop_id'])) {
				$shops[] = [
					'alias' => $provider['alias'],
					'name' => is_string($provider['name'] ?? null) ? $provider['name'] : $provider['alias'],
					'shopId' => (string)$provider['shop_id'],
				];
			}
		}
		return $shops;
	}

	/**
	 * @param array{alias: string, name: string, shopId: string} $shop
	 * @return array{accessToken: string, refreshToken: string, expiresIn: int}
	 * @throws PocketBookException if the login is refused
	 */
	public function login(array $shop, string $username, string $password): array {
		return $this->tokens($this->request('POST', 'auth/login/' . rawurlencode($shop['alias']), [
			'form_params' => [
				'shop_id' => $shop['shopId'],
				'username' => $username,
				'password' => $password,
				'client_id' => self::CLIENT_ID,
				'client_secret' => self::CLIENT_SECRET,
				'grant_type' => 'password',
				'language' => 'en',
			],
		]));
	}

	/**
	 * @return array{accessToken: string, refreshToken: string, expiresIn: int}
	 * @throws PocketBookException if the refresh token is not valid any more
	 */
	public function renew(string $accessToken, string $refreshToken): array {
		return $this->tokens($this->request('POST', 'auth/renew-token', [
			'headers' => ['Authorization' => 'Bearer ' . $accessToken],
			'form_params' => [
				'grant_type' => 'refresh_token',
				'refresh_token' => $refreshToken,
			],
		]));
	}

	/**
	 * @return list<array<mixed>>
	 */
	public function books(string $accessToken): array {
		$books = [];
		for ($offset = 0; $offset < self::MAX_ITEMS; $offset += self::PAGE_SIZE) {
			$data = $this->json($this->request('GET', 'books', [
				'headers' => ['Authorization' => 'Bearer ' . $accessToken],
				'query' => ['limit' => self::PAGE_SIZE, 'offset' => $offset],
			]));
			$added = 0;
			foreach (is_array($data['items'] ?? null) ? $data['items'] : [] as $item) {
				if (!is_array($item)) {
					continue;
				}
				$hash = $item['fast_hash'] ?? null;
				// a page that only repeats books means the offset is not supported
				if (is_string($hash) && $hash !== '' && !isset($books[$hash])) {
					$books[$hash] = $item;
					$added++;
				}
			}
			$total = is_numeric($data['total'] ?? null) ? (int)$data['total'] : 0;
			if ($added === 0 || count($books) >= $total) {
				break;
			}
		}
		return array_values($books);
	}

	/**
	 * Ids of the highlights, notes and bookmarks of a book
	 *
	 * @return list<string>
	 */
	public function noteIds(string $accessToken, string $fastHash): array {
		$data = $this->json($this->request('GET', 'notes', [
			'headers' => ['Authorization' => 'Bearer ' . $accessToken],
			'query' => ['fast_hash' => $fastHash],
		]));
		$ids = [];
		foreach ($data as $note) {
			if (is_array($note) && is_string($note['uuid'] ?? null)) {
				$ids[] = $note['uuid'];
			}
		}
		return array_slice($ids, 0, self::MAX_ITEMS);
	}

	/**
	 * @return array<mixed>
	 */
	public function note(string $accessToken, string $fastHash, string $uuid): array {
		return $this->json($this->request('GET', 'notes/' . rawurlencode($uuid), [
			'headers' => ['Authorization' => 'Bearer ' . $accessToken],
			'query' => ['fast_hash' => $fastHash],
		]));
	}

	/**
	 * @return array{accessToken: string, refreshToken: string, expiresIn: int}
	 */
	private function tokens(IResponse $response): array {
		$data = $this->json($response);
		if (!is_string($data['access_token'] ?? null) || !is_string($data['refresh_token'] ?? null)) {
			throw new PocketBookException('No token in the response of the PocketBook cloud', 0);
		}
		return [
			'accessToken' => $data['access_token'],
			'refreshToken' => $data['refresh_token'],
			'expiresIn' => is_numeric($data['expires_in'] ?? null) ? (int)$data['expires_in'] : 3600,
		];
	}

	/**
	 * @param array<string, mixed> $options
	 * @throws PocketBookException with the HTTP status as code, 0 if the cloud could not be reached
	 */
	private function request(string $method, string $path, array $options): IResponse {
		if (!$this->config->getSystemValueBool('has_internet_connection', true)) {
			throw new PocketBookException('The server has no internet connection (has_internet_connection)', 0);
		}
		$options['timeout'] = self::TIMEOUT;
		$options['headers'] = [
			...($options['headers'] ?? []),
			'User-Agent' => HttpFetcher::USER_AGENT,
			'Accept' => 'application/json',
		];
		$client = $this->clientService->newClient();
		try {
			return $method === 'POST' ? $client->post(self::BASE_URL . $path, $options) : $client->get(self::BASE_URL . $path, $options);
		} catch (\Exception $e) {
			// Guzzle's exceptions for HTTP errors have the status as code
			$status = $e->getCode();
			throw new PocketBookException('Request to the PocketBook cloud failed: ' . $e->getMessage(), $status >= 400 && $status < 600 ? $status : 0, $e);
		}
	}

	/**
	 * @return array<mixed>
	 */
	private function json(IResponse $response): array {
		$body = $response->getBody();
		$data = json_decode(is_string($body) ? $body : (string)stream_get_contents($body), true);
		if (!is_array($data)) {
			throw new PocketBookException('Unexpected response from the PocketBook cloud', 0);
		}
		return $data;
	}
}
