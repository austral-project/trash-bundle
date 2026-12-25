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

namespace Austral\TrashBundle\Entity;

use Austral\EntityBundle\Entity\Entity;
use Austral\TrashBundle\Entity\Interfaces\TrashItemInterface;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

/**
 * Austral Trash Item.
 *
 * One line by object in the trash. The object itself is not changed: its line in its table stays, TrashFilter hides
 * it as long as it has an item. The filter reads the table in SQL, so the name of the table and of its columns are
 * fixed: an application can add columns, not rename these.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @extends Entity<object>
 */
#[ORM\MappedSuperclass]
abstract class TrashItem extends Entity implements TrashItemInterface
{
  public const string TABLE = 'austral_trash_item';

  /**
   * @var string
   */
  #[ORM\Column(name: 'id', type: Types::STRING, length: 40)]
  #[ORM\Id]
  protected string $id;

  /**
   * @var class-string
   */
  #[ORM\Column(name: 'object_class', type: Types::STRING, length: 255)]
  protected string $objectClass;

  /**
   * @var string
   */
  #[ORM\Column(name: 'object_id', type: Types::STRING, length: 255)]
  protected string $objectId = '';

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'module', type: Types::STRING, length: 255, nullable: true)]
  protected ?string $module = null;

  /**
   * @var string
   */
  #[ORM\Column(name: 'label', type: Types::STRING, length: 255)]
  protected string $label = '';

  /**
   * @var \DateTimeImmutable
   */
  #[ORM\Column(name: 'deleted_at', type: Types::DATETIME_IMMUTABLE)]
  protected \DateTimeImmutable $deletedAt;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'deleted_by_id', type: Types::STRING, length: 40, nullable: true)]
  protected ?string $deletedById = null;

  /**
   * @var string|null
   */
  #[ORM\Column(name: 'deleted_by_name', type: Types::STRING, length: 255, nullable: true)]
  protected ?string $deletedByName = null;

  /**
   * @var TrashItemInterface|null
   */
  #[ORM\ManyToOne(targetEntity: TrashItemInterface::class)]
  #[ORM\JoinColumn(name: 'parent_item_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
  protected ?TrashItemInterface $parentItem = null;

  /**
   * The column is not named "references", a reserved word of SQL.
   *
   * @var list<array{class: class-string, id: string, field: string}>
   */
  #[ORM\Column(name: 'object_references', type: Types::JSON)]
  protected array $references = [];

  /**
   * @var array<string, array<array-key, mixed>>
   */
  #[ORM\Column(name: 'data', type: Types::JSON)]
  protected array $data = [];

  /**
   * TrashItem constructor
   */
  public function __construct()
  {
    parent::__construct();
    $this->id = Uuid::v7()->toRfc4122();
    $this->deletedAt = new \DateTimeImmutable();
  }

  /**
   * {@inheritDoc}
   */
  public function __toString(): string
  {
    return $this->label;
  }

  /**
   * arrayObject
   *
   * @return array<string, mixed>
   */
  public function arrayObject(): array
  {
    return [
      'id' => $this->getId(),
      'objectClass' => $this->objectClass,
      'objectId' => $this->objectId,
      'module' => $this->module,
      'label' => $this->label,
      'deletedAt' => $this->deletedAt->format(\DATE_ATOM),
      'deletedById' => $this->deletedById,
      'deletedByName' => $this->deletedByName,
    ];
  }

  /**
   * {@inheritDoc}
   */
  public function getObjectClass(): string
  {
    return $this->objectClass;
  }

  /**
   * {@inheritDoc}
   */
  public function setObjectClass(string $objectClass): static
  {
    $this->objectClass = $objectClass;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getObjectId(): string
  {
    return $this->objectId;
  }

  /**
   * {@inheritDoc}
   */
  public function setObjectId(string $objectId): static
  {
    $this->objectId = $objectId;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getModule(): ?string
  {
    return $this->module;
  }

  /**
   * {@inheritDoc}
   */
  public function setModule(?string $module): static
  {
    $this->module = $module;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getLabel(): string
  {
    return $this->label;
  }

  /**
   * {@inheritDoc}
   */
  public function setLabel(string $label): static
  {
    $this->label = mb_substr($label, 0, 255);

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getDeletedAt(): \DateTimeImmutable
  {
    return $this->deletedAt;
  }

  /**
   * {@inheritDoc}
   */
  public function setDeletedAt(\DateTimeImmutable $deletedAt): static
  {
    $this->deletedAt = $deletedAt;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getDeletedById(): ?string
  {
    return $this->deletedById;
  }

  /**
   * {@inheritDoc}
   */
  public function getDeletedByName(): ?string
  {
    return $this->deletedByName;
  }

  /**
   * {@inheritDoc}
   */
  public function setDeletedBy(?string $id, ?string $name): static
  {
    $this->deletedById = $id;
    $this->deletedByName = null !== $name ? mb_substr($name, 0, 255) : null;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getParentItem(): ?TrashItemInterface
  {
    return $this->parentItem;
  }

  /**
   * {@inheritDoc}
   */
  public function setParentItem(?TrashItemInterface $parentItem): static
  {
    $this->parentItem = $parentItem;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getReferences(): array
  {
    return $this->references;
  }

  /**
   * {@inheritDoc}
   */
  public function setReferences(array $references): static
  {
    $this->references = $references;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getData(string $name): array
  {
    return $this->data[$name] ?? [];
  }

  /**
   * {@inheritDoc}
   */
  public function setData(string $name, array $data): static
  {
    if ([] === $data)
    {
      unset($this->data[$name]);
    }
    else
    {
      $this->data[$name] = $data;
    }

    return $this;
  }
}
