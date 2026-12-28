<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BookLibrary\Db;

use OCP\AppFramework\Db\Entity;
use OCP\DB\Types;

/**
 * @method string getUserId()
 * @method void setUserId(string $userId)
 * @method int getFolderId()
 * @method void setFolderId(int $folderId)
 * @method int|null getFileId()
 * @method void setFileId(?int $fileId)
 * @method string|null getTitle()
 * @method void setTitle(?string $title)
 * @method string|null getAuthor()
 * @method void setAuthor(?string $author)
 * @method string|null getAuthors()
 * @method void setAuthors(?string $authors)
 * @method string|null getIsbn()
 * @method void setIsbn(?string $isbn)
 * @method string|null getLanguage()
 * @method void setLanguage(?string $language)
 * @method string|null getPublisher()
 * @method void setPublisher(?string $publisher)
 * @method string|null getPublished()
 * @method void setPublished(?string $published)
 * @method string|null getDescription()
 * @method void setDescription(?string $description)
 * @method bool getHasCover()
 * @method void setHasCover(bool $hasCover)
 * @method string getSourceVersion()
 * @method void setSourceVersion(string $sourceVersion)
 * @method string getStatus()
 * @method void setStatus(string $status)
 * @method int|null getFinishedAt()
 * @method void setFinishedAt(?int $finishedAt)
 * @method int|null getUpNext()
 * @method void setUpNext(?int $upNext)
 * @method int|null getRating()
 * @method void setRating(?int $rating)
 * @method string|null getFormats()
 * @method void setFormats(?string $formats)
 * @method string|null getLinks()
 * @method void setLinks(?string $links)
 * @method int getAddedAt()
 * @method void setAddedAt(int $addedAt)
 */
class Book extends Entity {
	public const STATUS_UNREAD = 'unread';
	public const STATUS_READING = 'reading';
	public const STATUS_READ = 'read';
	public const STATUS_DNF = 'dnf';
	public const STATUSES = [self::STATUS_UNREAD, self::STATUS_READING, self::STATUS_READ, self::STATUS_DNF];
	public const RATING_MIN = 1;
	public const RATING_MAX = 5;
	public const TITLE_MAX_LENGTH = 512;
	public const AUTHOR_MAX_LENGTH = 255;
	public const LANGUAGE_MAX_LENGTH = 32;
	public const PUBLISHER_MAX_LENGTH = 512;
	public const PUBLISHED_MAX_LENGTH = 64;
	public const DESCRIPTION_MAX_LENGTH = 20000;

	protected $userId;
	/** file id of the book's folder, identifies the book */
	protected $folderId;
	/** file id of the EPUB in the folder, null if there is none */
	protected $fileId;
	protected $title;
	protected $author;
	/** JSON list of {name, sortName} */
	protected $authors;
	protected $isbn;
	protected $language;
	protected $publisher;
	protected $published;
	protected $description;
	protected $hasCover = false;
	/** fingerprint of the files the metadata was read from, see BookEntry */
	protected $sourceVersion = '';
	protected $addedAt = 0;
	/** one of the STATUS_* constants */
	protected $status = self::STATUS_UNREAD;
	protected $finishedAt;
	/** position in the "Up next" list, null if the book is not in it */
	protected $upNext;
	/** star rating from RATING_MIN to RATING_MAX, null if not rated */
	protected $rating;
	/** comma separated formats (paper, ebook, audio), null if not indexed since they exist */
	protected $formats;
	/** JSON object of links by format, see BookMetadata::$links */
	protected $links;

	public function __construct() {
		$this->addType('folderId', Types::BIGINT);
		$this->addType('fileId', Types::BIGINT);
		$this->addType('hasCover', Types::BOOLEAN);
		$this->addType('addedAt', Types::BIGINT);
		$this->addType('finishedAt', Types::BIGINT);
		$this->addType('upNext', Types::INTEGER);
		$this->addType('rating', Types::SMALLINT);
	}

	/**
	 * The formats the user has the book in, see BookMetadata::FORMATS
	 *
	 * @return list<'paper'|'ebook'|'audio'>
	 */
	public function getFormatList(): array {
		$formats = $this->getFormats();
		if ($formats === null) {
			// indexed before formats existed
			return [$this->getFileId() === null ? 'paper' : 'ebook'];
		}
		$list = [];
		foreach (explode(',', $formats) as $format) {
			if ($format === 'paper' || $format === 'ebook' || $format === 'audio') {
				$list[] = $format;
			}
		}
		return $list;
	}

	/**
	 * @param list<string> $formats
	 */
	public function setFormatList(array $formats): void {
		$this->setFormats(implode(',', $formats));
	}

	/**
	 * @return array<string, string> URL by format
	 */
	public function getLinkMap(): array {
		$links = json_decode($this->getLinks() ?? '{}', true);
		return is_array($links) ? array_filter($links, 'is_string') : [];
	}

	/**
	 * @param array<string, string> $links
	 */
	public function setLinkMap(array $links): void {
		$this->setLinks($links === [] ? null : json_encode($links, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
	}

	/**
	 * @return list<array{name: string, sortName: ?string}>
	 */
	public function getAuthorList(): array {
		$authors = json_decode($this->getAuthors() ?? '[]', true);
		return is_array($authors) ? $authors : [];
	}

	/**
	 * Sets the authors and the comma separated display string
	 *
	 * @param list<array{name: string, sortName: ?string}> $authors
	 */
	public function setAuthorList(array $authors): void {
		$this->setAuthors(json_encode($authors, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
		$names = implode(', ', array_column($authors, 'name'));
		$this->setAuthor($names === '' ? null : mb_substr($names, 0, 512));
	}
}
