<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/*
 * Stubs for classes the public API (nextcloud/ocp) refers to, but doesn't
 * contain. Only used by psalm.
 */

namespace OC\Hooks {
	interface Emitter {
		public function listen(string $scope, string $method, callable $callback);
		public function removeListener(?string $scope = null, ?string $method = null, ?callable $callback = null);
	}
}

namespace OC {
	class Image implements \OCP\IImage {
		public function __construct(?\OCP\IConfig $config = null, ?\OCP\IAppConfig $appConfig = null, ?\Psr\Log\LoggerInterface $logger = null) {
		}
		public function loadFromData(string $str): \GdImage|false {
		}
		public function valid(): bool {
		}
		public function mimeType(): ?string {
		}
		public function width(): int {
		}
		public function height(): int {
		}
		public function widthTopLeft(): int {
		}
		public function heightTopLeft(): int {
		}
		public function show(?string $mimeType = null): bool {
		}
		public function save(?string $filePath = null, ?string $mimeType = null): bool {
		}
		public function resource() {
		}
		public function dataMimeType(): ?string {
		}
		public function data(): ?string {
		}
		public function getOrientation(): int {
		}
		public function fixOrientation(): bool {
		}
		public function resize(int $maxSize): bool {
		}
		public function preciseResize(int $width, int $height): bool {
		}
		public function centerCrop(int $size = 0): bool {
		}
		public function crop(int $x, int $y, int $w, int $h): bool {
		}
		public function fitIn(int $maxWidth, int $maxHeight): bool {
		}
		public function scaleDownToFit(int $maxWidth, int $maxHeight): bool {
		}
		public function copy(): \OCP\IImage {
		}
		public function cropCopy(int $x, int $y, int $w, int $h): \OCP\IImage {
		}
		public function preciseResizeCopy(int $width, int $height): \OCP\IImage {
		}
		public function resizeCopy(int $maxSize): \OCP\IImage {
		}
	}
}

namespace Doctrine\DBAL\Schema {
	class Table {
		public function addColumn(string $name, string $typeName, array $options = []): Column {
		}
		public function hasColumn(string $name): bool {
		}
		public function getColumn(string $name): Column {
		}
		public function setPrimaryKey(array $columnNames, $indexName = false): self {
		}
		public function addIndex(array $columnNames, ?string $indexName = null, array $flags = [], array $options = []): self {
		}
		public function addUniqueIndex(array $columnNames, ?string $indexName = null, array $options = []): self {
		}
	}
	class Column {
	}
}

/*
 * The Text app's event to load its editor, see PageController. The app is
 * optional, so the class is checked with class_exists() before it is used.
 */

namespace OCA\Text\Event {
	class LoadEditor extends \OCP\EventDispatcher\Event {
	}
}

/*
 * The Files app's event to load the scripts of other apps, see
 * LoadFilesScriptsListener.
 */

namespace OCA\Files\Event {
	class LoadAdditionalScriptsEvent extends \OCP\EventDispatcher\Event {
	}
}
