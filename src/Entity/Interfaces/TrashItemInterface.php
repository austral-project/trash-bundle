<?php

/*
 * This file is part of the Austral Trash Bundle package.
 *
 * (c) Austral <support@austral.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Austral\TrashBundle\Entity\Interfaces;

use Austral\Contracts\Entity\EntityInterface;

/**
 * Austral Trash Item Interface.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @extends EntityInterface<object>
 */
interface TrashItemInterface extends EntityInterface
{
  /**
   * getObjectClass
   * Class of the object, the root class of its hierarchy of entities.
   *
   * @return class-string
   */
  public function getObjectClass(): string;

  /**
   * setObjectClass
   *
   * @param class-string $objectClass
   *
   * @return $this
   */
  public function setObjectClass(string $objectClass): static;

  /**
   * getObjectId
   *
   * @return string
   */
  public function getObjectId(): string;

  /**
   * setObjectId
   *
   * @param string $objectId
   *
   * @return $this
   */
  public function setObjectId(string $objectId): static;

  /**
   * getModule
   * Path of the module of the admin where the object was deleted, null when it was not deleted from a module.
   *
   * @return string|null
   */
  public function getModule(): ?string;

  /**
   * setModule
   *
   * @param string|null $module
   *
   * @return $this
   */
  public function setModule(?string $module): static;

  /**
   * getLabel
   * The object as a text, when it was deleted.
   *
   * @return string
   */
  public function getLabel(): string;

  /**
   * setLabel
   *
   * @param string $label
   *
   * @return $this
   */
  public function setLabel(string $label): static;

  /**
   * getDeletedAt
   *
   * @return \DateTimeImmutable
   */
  public function getDeletedAt(): \DateTimeImmutable;

  /**
   * setDeletedAt
   *
   * @param \DateTimeImmutable $deletedAt
   *
   * @return $this
   */
  public function setDeletedAt(\DateTimeImmutable $deletedAt): static;

  /**
   * getDeletedById
   * Id of the user who deleted the object, null without user (command, worker).
   *
   * @return string|null
   */
  public function getDeletedById(): ?string;

  /**
   * getDeletedByName
   * Name of this user when he deleted the object: kept when the user is deleted.
   *
   * @return string|null
   */
  public function getDeletedByName(): ?string;

  /**
   * setDeletedBy
   *
   * @param string|null $id
   * @param string|null $name
   *
   * @return $this
   */
  public function setDeletedBy(?string $id, ?string $name): static;

  /**
   * getParentItem
   * The item of the object deleted by the user, when this one was put in the trash with it.
   *
   * @return TrashItemInterface|null
   */
  public function getParentItem(): ?self;

  /**
   * setParentItem
   *
   * @param TrashItemInterface|null $parentItem
   *
   * @return $this
   */
  public function setParentItem(?self $parentItem): static;

  /**
   * getReferences
   * The links to the object set to null when it was put in the trash, given back when it is restored.
   *
   * @return list<array{class: class-string, id: string, field: string}>
   */
  public function getReferences(): array;

  /**
   * setReferences
   *
   * @param list<array{class: class-string, id: string, field: string}> $references
   *
   * @return $this
   */
  public function setReferences(array $references): static;

  /**
   * getData
   * What a bridge keeps with the object to restore it, by name of bridge.
   *
   * @param string $name
   *
   * @return array<array-key, mixed>
   */
  public function getData(string $name): array;

  /**
   * setData
   *
   * @param string                  $name
   * @param array<array-key, mixed> $data empty: removed
   *
   * @return $this
   */
  public function setData(string $name, array $data): static;
}
