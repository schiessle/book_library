<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Bjoern Schiessle
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\EbookLibrary\Service;

use OCP\IL10N;
use OCP\IUser;
use OCP\SystemTag\ISystemTag;
use OCP\SystemTag\ISystemTagManager;
use OCP\SystemTag\ISystemTagObjectMapper;
use OCP\SystemTag\TagAlreadyExistsException;
use OCP\SystemTag\TagCreationForbiddenException;
use OCP\SystemTag\TagNotFoundException;

/**
 * Books are tagged with the regular Nextcloud (system) tags. The tags are
 * assigned to the book folder, so they are visible in the Files app as well.
 */
class TagService {
	private const OBJECT_TYPE = 'files';

	public function __construct(
		private ISystemTagManager $tagManager,
		private ISystemTagObjectMapper $objectMapper,
		private IL10N $l10n,
	) {
	}

	/**
	 * @param int[] $folderIds
	 * @return array<int, list<array{id: string, name: string}>> tags by folder id
	 */
	public function getTagsForFolders(IUser $user, array $folderIds): array {
		if ($folderIds === []) {
			return [];
		}
		$result = [];
		$tagIdsByObject = [];
		foreach (array_chunk(array_map('strval', $folderIds), 500) as $chunk) {
			$tagIdsByObject += $this->objectMapper->getTagIdsForObjects($chunk, self::OBJECT_TYPE);
		}
		$allTagIds = array_unique(array_merge([], ...array_values($tagIdsByObject)));
		if ($allTagIds === []) {
			return [];
		}
		$tags = $this->tagManager->getTagsByIds($allTagIds, $user);
		foreach ($tagIdsByObject as $objectId => $tagIds) {
			foreach ($tagIds as $tagId) {
				if (isset($tags[$tagId]) && $this->tagManager->canUserSeeTag($tags[$tagId], $user)) {
					$result[(int)$objectId][] = $this->serialize($tags[$tagId]);
				}
			}
		}
		foreach ($result as &$list) {
			usort($list, fn ($a, $b) => strnatcasecmp($a['name'], $b['name']));
		}
		return $result;
	}

	/**
	 * Names of all tags the user may assign, used for auto completion.
	 *
	 * @return list<array{id: string, name: string}>
	 */
	public function getAssignableTags(IUser $user): array {
		$tags = [];
		foreach ($this->tagManager->getAllTags(true) as $tag) {
			if ($this->tagManager->canUserAssignTag($tag, $user)) {
				$tags[] = $this->serialize($tag);
			}
		}
		usort($tags, fn ($a, $b) => strnatcasecmp($a['name'], $b['name']));
		return $tags;
	}

	/**
	 * Replace the tags of a book with the given tag names. Tags which don't
	 * exist yet are created.
	 *
	 * @param string[] $names
	 */
	public function setTags(IUser $user, int $folderId, array $names): void {
		$wanted = [];
		foreach ($names as $name) {
			$tag = $this->getOrCreateTag($user, $name);
			$wanted[$tag->getId()] = $tag;
		}

		$current = $this->objectMapper->getTagIdsForObjects([(string)$folderId], self::OBJECT_TYPE)[(string)$folderId] ?? [];
		$currentTags = $current === [] ? [] : $this->tagManager->getTagsByIds($current, $user);

		$remove = [];
		foreach ($currentTags as $tag) {
			if (!isset($wanted[$tag->getId()])
				&& $this->tagManager->canUserSeeTag($tag, $user)
				&& $this->tagManager->canUserAssignTag($tag, $user)) {
				$remove[] = $tag->getId();
			}
		}
		$add = array_values(array_diff(array_keys($wanted), $current));

		if ($remove !== []) {
			$this->objectMapper->unassignTags((string)$folderId, self::OBJECT_TYPE, $remove);
		}
		if ($add !== []) {
			$this->objectMapper->assignTags((string)$folderId, self::OBJECT_TYPE, array_map('strval', $add));
		}
	}

	/**
	 * @throws LibraryException
	 */
	private function getOrCreateTag(IUser $user, string $name): ISystemTag {
		$name = trim($name);
		if ($name === '') {
			throw new LibraryException($this->l10n->t('Tag names must not be empty'));
		}
		try {
			$tag = $this->tagManager->getTag($name, true, true);
		} catch (TagNotFoundException) {
			$forbidden = new LibraryException($this->l10n->t('You are not allowed to create the tag "%s"', [$name]), 403);
			if (!$this->tagManager->canUserCreateTag($user)) {
				throw $forbidden;
			}
			try {
				// created for the logged in user, the one making this request
				$tag = $this->tagManager->createTag($name, true, true);
			} catch (TagAlreadyExistsException) {
				$tag = $this->tagManager->getTag($name, true, true);
			} catch (TagCreationForbiddenException) {
				throw $forbidden;
			}
		}
		if (!$this->tagManager->canUserAssignTag($tag, $user)) {
			throw new LibraryException($this->l10n->t('You are not allowed to assign the tag "%s"', [$name]), 403);
		}
		return $tag;
	}

	/**
	 * @return array{id: string, name: string}
	 */
	private function serialize(ISystemTag $tag): array {
		return ['id' => $tag->getId(), 'name' => $tag->getName()];
	}
}
