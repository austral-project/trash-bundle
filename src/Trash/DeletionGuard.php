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

namespace Austral\TrashBundle\Trash;

use Austral\TrashBundle\Entity\Interfaces\TrashItemInterface;
use Austral\TrashBundle\Exception\TrashRefusedException;
use Austral\TrashBundle\Filter\FilterScope;
use Austral\TrashBundle\Query\TrashIdFunction;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\QueryBuilder;

/**
 * Austral Deletion Guard.
 *
 * The real deletion of an object that does not go to the trash (trash disabled, module excluded, entity without trash)
 * when objects of the trash reference it: Doctrine does not see them, the database would refuse the deletion or take them
 * away without a word. The deletion is refused, except for the references "SET NULL", set to null. The entities deleted
 * in cascade with the object are checked too.
 *
 * Only for the classes that an entity with a trash references, themselves or by their cascades (metadata of Doctrine):
 * no query for the others. The entities deleted in cascade are followed by their identifiers, without being loaded: those
 * that the database deletes must not stay in the memory of the entity manager.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class DeletionGuard
{
  /**
   * Entities by query.
   */
  private const int CHUNK = 500;

  /**
   * @var array<class-string, bool>
   */
  private array $concerned = [];

  /**
   * DeletionGuard constructor
   *
   * @param EntityManagerInterface           $entityManager
   * @param ReferenceInspector               $references
   * @param FilterScope                      $scope
   * @param class-string<TrashItemInterface> $itemClass
   */
  public function __construct(
    private readonly EntityManagerInterface $entityManager,
    private readonly ReferenceInspector $references,
    private readonly FilterScope $scope,
    private readonly string $itemClass,
  ) {
  }

  /**
   * prepare
   * To call before the deletion: the references set to null are saved by its flush. Nothing changes when it is refused.
   *
   * @param object $object
   *
   * @return void
   *
   * @throws TrashRefusedException when objects of the trash need the object
   */
  public function prepare(object $object): void
  {
    if ($this->entityManager->getMetadataFactory()->isTransient($object::class) || !$this->isConcerned($object::class))
    {
      return;
    }
    $metadata = $this->entityManager->getClassMetadata($object::class);
    $blockers = [];
    $nullable = [];
    $done = [];
    $levels = [[$metadata->name, array_values($metadata->getIdentifierValues($object))]];
    while (null !== ([$class, $ids] = array_shift($levels)))
    {
      $ids = array_values(array_filter($ids, static fn (mixed $id): bool => !isset($done[$class][(string) $id])));
      foreach ($ids as $id)
      {
        $done[$class][(string) $id] = true;
      }
      foreach (array_chunk($ids, self::CHUNK) as $chunk)
      {
        foreach ($this->inbound($class) as $reference)
        {
          if ($reference->trashable && ReferenceType::SetNull === $reference->type)
          {
            foreach ($this->sources($reference, $chunk) as $source)
            {
              $nullable[] = [$source, $reference->field];
            }
          }
          elseif ($reference->trashable && ($count = $this->count($reference, $chunk)) > 0)
          {
            $blockers[$reference->class] = ($blockers[$reference->class] ?? 0) + $count;
          }
          if (ReferenceType::Cascade === $reference->type && $this->isConcerned($reference->class))
          {
            $levels[] = [$reference->class, $this->dependentIds($reference, $chunk)];
          }
        }
        foreach ($this->references->cascadeFields($class) as $field => $target)
        {
          $targetIds = $this->targetIds($class, $field, $target, $chunk);
          if (($count = $this->countTrashed($target, $targetIds)) > 0)
          {
            $blockers[$target] = ($blockers[$target] ?? 0) + $count;
          }
          $levels[] = [$target, $targetIds];
        }
      }
    }
    if ([] !== $blockers)
    {
      $label = $object instanceof \Stringable ? (string) $object : $object::class;
      $list = TrashRefusedException::listOf($blockers);

      throw new TrashRefusedException(\sprintf('"%s" cannot be deleted, it is used by items of the trash: %s.', $label, $list), 'trash.refused.trashed', ['%label%' => $label, '%references%' => $list]);
    }
    foreach ($nullable as [$source, $field])
    {
      $this->entityManager->getClassMetadata($source::class)->setFieldValue($source, $field, null);
    }
  }

  /**
   * isConcerned
   * An entity with a trash references the class, or a class deleted in cascade with it.
   *
   * @param class-string $class
   *
   * @return bool
   */
  private function isConcerned(string $class): bool
  {
    if (isset($this->concerned[$class]))
    {
      return $this->concerned[$class];
    }
    $classes = [$class];
    for ($index = 0; $index < \count($classes); ++$index)
    {
      foreach ($this->inbound($classes[$index]) as $reference)
      {
        if ($reference->trashable)
        {
          return $this->concerned[$class] = true;
        }
        if (ReferenceType::Cascade === $reference->type && !\in_array($reference->class, $classes, true))
        {
          $classes[] = $reference->class;
        }
      }
      foreach ($this->references->cascadeFields($classes[$index]) as $cascaded)
      {
        if ($this->references->isTrashable($cascaded))
        {
          return $this->concerned[$class] = true;
        }
        if (!\in_array($cascaded, $classes, true))
        {
          $classes[] = $cascaded;
        }
      }
    }

    return $this->concerned[$class] = false;
  }

  /**
   * inbound
   * The references to a class and to the classes of its hierarchy: the entities deleted in cascade are known by their id.
   *
   * @param class-string $class
   *
   * @return list<InboundReference>
   */
  private function inbound(string $class): array
  {
    $references = [];
    foreach ([$class, ...$this->entityManager->getClassMetadata($class)->subClasses] as $one)
    {
      foreach ($this->references->inbound($one) as $reference)
      {
        $references["{$reference->class}::{$reference->field}"] = $reference;
      }
    }

    return array_values($references);
  }

  /**
   * dependentIds
   * The live entities deleted with objects because they reference them.
   *
   * @param InboundReference $reference
   * @param list<mixed>      $ids       identifiers of the objects
   *
   * @return list<mixed>
   */
  private function dependentIds(InboundReference $reference, array $ids): array
  {
    $metadata = $this->entityManager->getClassMetadata($reference->class);
    if (!$this->isReadable($metadata))
    {
      return [];
    }

    return $this->entityManager->createQueryBuilder()
      ->select("source.{$metadata->getSingleIdentifierFieldName()}")
      ->from($reference->class, 'source')
      ->where("source.{$reference->field} IN (:ids)")
      ->setParameter('ids', $ids)
      ->getQuery()
      ->getSingleColumnResult();
  }

  /**
   * targetIds
   * The entities deleted with objects because these ones reference them with cascade "remove", in the trash or not.
   *
   * @param class-string $class
   * @param string       $field
   * @param class-string $target class of the association
   * @param list<mixed>  $ids    identifiers of the objects
   *
   * @return list<mixed>
   */
  private function targetIds(string $class, string $field, string $target, array $ids): array
  {
    $metadata = $this->entityManager->getClassMetadata($class);
    $targetMetadata = $this->entityManager->getClassMetadata($target);
    if (!$this->isReadable($metadata) || !$this->isReadable($targetMetadata))
    {
      return [];
    }

    return $this->scope->withTrash(fn (): array => $this->entityManager->createQueryBuilder()
      ->select("target.{$targetMetadata->getSingleIdentifierFieldName()}")
      ->from($class, 'source')
      ->innerJoin("source.{$field}", 'target')
      ->where("source.{$metadata->getSingleIdentifierFieldName()} IN (:ids)")
      ->setParameter('ids', $ids)
      ->getQuery()
      ->getSingleColumnResult());
  }

  /**
   * isReadable
   * The entity has one identifier, a field: the others are not followed.
   *
   * @param ClassMetadata<object> $metadata
   *
   * @return bool
   */
  private function isReadable(ClassMetadata $metadata): bool
  {
    return !$metadata->isIdentifierComposite && $metadata->hasField($metadata->getSingleIdentifierFieldName());
  }

  /**
   * countTrashed
   *
   * @param class-string $class
   * @param list<mixed>  $ids
   *
   * @return int number of these objects in the trash
   */
  private function countTrashed(string $class, array $ids): int
  {
    if ([] === $ids || !$this->references->isTrashable($class))
    {
      return 0;
    }

    return (int) $this->entityManager->createQueryBuilder()
      ->select('COUNT(item.id)')
      ->from($this->itemClass, 'item')
      ->where('item.objectClass = :class')
      ->andWhere('item.objectId IN (:ids)')
      ->setParameter('class', $this->entityManager->getClassMetadata($class)->rootEntityName)
      ->setParameter('ids', array_map(strval(...), $ids), ArrayParameterType::STRING)
      ->getQuery()
      ->getSingleScalarResult();
  }

  /**
   * sources
   * The objects of the trash with a reference to objects.
   *
   * @param InboundReference $reference
   * @param list<mixed>      $ids       identifiers of the objects
   *
   * @return list<object>
   */
  private function sources(InboundReference $reference, array $ids): array
  {
    /* @var list<object> */
    return $this->scope->withTrash(fn (): array => $this->queryBuilder($reference, $ids)->select('source')->getQuery()->getResult());
  }

  /**
   * count
   * Their number, without loading them.
   *
   * @param InboundReference $reference
   * @param list<mixed>      $ids
   *
   * @return int
   */
  private function count(InboundReference $reference, array $ids): int
  {
    return $this->scope->withTrash(fn (): int => (int) $this->queryBuilder($reference, $ids)
      ->select("COUNT(IDENTITY(source.{$reference->field}))")
      ->getQuery()
      ->getSingleScalarResult());
  }

  /**
   * queryBuilder
   * The entities with a reference to objects, those in the trash only; to execute with the trash visible.
   *
   * @param InboundReference $reference
   * @param list<mixed>      $ids
   *
   * @return QueryBuilder
   */
  private function queryBuilder(InboundReference $reference, array $ids): QueryBuilder
  {
    $metadata = $this->entityManager->getClassMetadata($reference->class);

    return $this->entityManager->createQueryBuilder()
      ->from($reference->class, 'source')
      ->where("source.{$reference->field} IN (:ids)")
      ->andWhere(\sprintf('EXISTS (SELECT item.id FROM %s item WHERE item.objectClass = :class AND item.objectId = %s(source.%s))', $this->itemClass, TrashIdFunction::NAME, $metadata->getSingleIdentifierFieldName()))
      ->setParameter('ids', $ids)
      ->setParameter('class', $metadata->rootEntityName);
  }
}
