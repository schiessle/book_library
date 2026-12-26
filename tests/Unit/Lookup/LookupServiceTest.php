<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Tests\Unit\Lookup;

use OCA\BookLibrary\Lookup\BookCandidate;
use OCA\BookLibrary\Lookup\HttpFetcher;
use OCA\BookLibrary\Lookup\LookupService;
use OCA\BookLibrary\Service\LibraryException;
use OCP\IAppConfig;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\IConfig;
use OCP\IL10N;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class LookupServiceTest extends TestCase {
	private IAppConfig&MockObject $appConfig;
	private HttpFetcher&MockObject $http;
	private LookupService $service;

	protected function setUp(): void {
		parent::setUp();
		$this->appConfig = $this->createMock(IAppConfig::class);
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValueBool')->willReturn(true);
		$this->http = $this->createMock(HttpFetcher::class);
		$cacheFactory = $this->createMock(ICacheFactory::class);
		$cacheFactory->method('createDistributed')->willReturn($this->createMock(ICache::class));
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$this->service = new LookupService($this->appConfig, $config, $this->http, $cacheFactory, $l10n, $this->createMock(LoggerInterface::class));
	}

	public function testTheSearchIsOffByDefault(): void {
		$this->appConfig->method('getValueBool')->willReturnArgument(2);
		$this->http->expects($this->never())->method($this->anything());

		$this->expectException(LibraryException::class);
		$this->expectExceptionMessage('The online search is turned off');
		$this->service->search('Der Schwarm');
	}

	public function testCoversAreOnlyFetchedWhenTheSearchIsOn(): void {
		$this->appConfig->method('getValueBool')->willReturn(false);
		$this->http->expects($this->never())->method($this->anything());

		$this->expectException(LibraryException::class);
		$this->service->fetchCover('openlibrary:997423');
	}

	public function testUnknownCoverReferencesAreRejected(): void {
		$this->appConfig->method('getValueBool')->willReturn(true);
		$this->appConfig->method('getValueString')->willReturn('');
		$this->http->expects($this->never())->method($this->anything());

		$this->expectException(LibraryException::class);
		$this->service->fetchCover('googlebooks:abcdef');
	}

	public function testResultsAreMixedAndDuplicatesCompleted(): void {
		$merged = $this->service->merge([
			[
				new BookCandidate('openlibrary', 'Der Schwarm', ['Frank Schätzing'], '9783596164530', null, '2005', null, null, 'openlibrary:1'),
				new BookCandidate('openlibrary', 'Il quinto giorno'),
			],
			[
				new BookCandidate('dnb', 'Der Schwarm', ['Frank Schätzing'], '9783596164530', 'Fischer', '2005', 'de', 'A novel', 'dnb:9783596164530'),
				new BookCandidate('dnb', 'Abysses'),
			],
		]);

		$this->assertSame(['Der Schwarm', 'Il quinto giorno', 'Abysses'], array_map(fn ($c) => $c->title, $merged));
		$this->assertSame('openlibrary', $merged[0]->source);
		$this->assertSame('Fischer', $merged[0]->publisher, 'completed by the DNB');
		$this->assertSame('de', $merged[0]->language);
		$this->assertSame('openlibrary:1', $merged[0]->cover, 'the first cover is kept');
	}

	public function testInvalidGoogleKeysAreRejected(): void {
		$this->appConfig->expects($this->never())->method('setValueString');

		$this->expectException(LibraryException::class);
		$this->service->configure(true, 'not a key!');
	}
}
