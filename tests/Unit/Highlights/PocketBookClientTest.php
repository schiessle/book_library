<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Tests\Unit\Highlights;

use OCA\BookLibrary\Highlights\PocketBook\PocketBookClient;
use OCA\BookLibrary\Highlights\PocketBook\PocketBookException;
use OCP\Http\Client\IClientService;
use OCP\IConfig;
use PHPUnit\Framework\TestCase;

class PocketBookClientTest extends TestCase {
	public function testNoRequestsWithoutInternetConnection(): void {
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValueBool')->with('has_internet_connection', true)->willReturn(false);
		$clientService = $this->createMock(IClientService::class);
		$clientService->expects($this->never())->method('newClient');

		$this->expectException(PocketBookException::class);
		(new PocketBookClient($clientService, $config))->shops('jane@example.com');
	}
}
