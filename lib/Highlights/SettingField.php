<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Highlights;

/**
 * A field of the form to connect an account, see
 * IHighlightProvider::getSettingFields()
 *
 * @since 1.1.0
 */
class SettingField {
	public const TYPE_TEXT = 'text';
	public const TYPE_EMAIL = 'email';
	/** not shown again after the account is connected */
	public const TYPE_PASSWORD = 'password';

	/**
	 * @param string $key key of the value passed to connect()
	 * @param string $label translated label
	 * @param self::TYPE_* $type
	 * @param ?string $hint translated explanation, shown below the field
	 */
	public function __construct(
		public readonly string $key,
		public readonly string $label,
		public readonly string $type = self::TYPE_TEXT,
		public readonly bool $required = true,
		public readonly ?string $hint = null,
	) {
	}

	/**
	 * @return array{key: string, label: string, type: string, required: bool, hint: ?string}
	 */
	public function toArray(): array {
		return [
			'key' => $this->key,
			'label' => $this->label,
			'type' => $this->type,
			'required' => $this->required,
			'hint' => $this->hint,
		];
	}
}
