<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Lookup;

use OCP\Http\Client\IClientService;

/**
 * GET requests to the online catalogs. Nextcloud's HTTP client uses the
 * proxy of the instance and refuses local addresses.
 */
class HttpFetcher {
	private const TIMEOUT = 10;
	public const USER_AGENT = 'Nextcloud Book library';

	public function __construct(
		private IClientService $clientService,
	) {
	}

	/**
	 * @return array<mixed>
	 * @throws \RuntimeException if the response is no JSON object
	 */
	public function json(string $url): array {
		$data = json_decode($this->text($url), true);
		if (!is_array($data)) {
			throw new \RuntimeException('Unexpected response from ' . parse_url($url, PHP_URL_HOST));
		}
		return $data;
	}

	public function text(string $url): string {
		$response = $this->clientService->newClient()->get($url, [
			'timeout' => self::TIMEOUT,
			'headers' => ['User-Agent' => self::USER_AGENT],
		]);
		$body = $response->getBody();
		return is_string($body) ? $body : (string)stream_get_contents($body);
	}
}
