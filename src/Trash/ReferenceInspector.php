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

use Austral\Contracts\Translate\TranslateChildInterface;
use Austral\Contracts\Translate\TranslateMasterInterface;
use Austral\Contracts\Trash\TrashableInterface;
use Austral\TrashBundle\Filter\ObjectIdentifier;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Mapping\ToOneOwningSideMapping;

/**
 * Austral Reference Inspector.
 *
 * The links between an object and the other entities, from the metadata of Doctrine: what a real deletion would do
 * decides what the trash does.
 *
 * The queries follow the filter of the trash: enabled, only the live entities are seen; suspended (FilterScope), those
 * in the trash too. The translations of an object (TranslateChildInterface) belong to it: they are not references. The
 * associations to many (join tables) are not either: the filter hides the object from them.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ReferenceInspector
{
  /**
   * @var array<class-string, list<InboundReference>>
   */
  private array $inbound = [];

  /**
   * ReferenceInspector constructor
   *
   * @param EntityManagerInterface $entityManager
   */
  public function __construct(private readonly EntityManagerInterface $entityManager)
  {
  }

  /**
   * isTrashable
   * The objects of a class can go to the trash: it implements TrashableInterface and its identifier is supported.
   *
   * @param object|class-string $objectOrClass
   *
   * @return bool
   */
  public function isTrashable(object|string $objectOrClass): bool
  {
    $class = \is_object($objectOrClass) ? $objectOrClass::class : $objectOrClass;

    return is_a($class, TrashableInterface::class, true)
      && !$this->entityManager->getMetadataFactory()->isTransient($class)
      && ObjectIdentifier::isSupported($this->entityManager->getClassMetadata($class));
  }

  /**
   * dependents
   * The trashable objects deleted with an object because they reference it.
   *
   * @param object $object
   *
   * @return list<object>
   */
  public function dependents(object $object): array
  {
    $dependents = [];
    foreach ($this->inbound($object::class) as $reference)
    {
      if (ReferenceType::Cascade === $reference->type)
      {
        array_push($dependents, ...$this->select($reference, $object));
      }
    }

    return array_values(array_filter($dependents, fn (object $dependent): bool => $this->isTrashable($dependent)));
  }

  /**
   * cascaded
   * The trashable objects deleted with an object because it references them, with cascade "remove"; the inverse sides are
   * in dependents(). Read in the object, without query on them: they can be in the trash already.
   *
   * @param object $object
   *
   * @return list<object>
   */
  public function cascaded(object $object): array
  {
    $cascaded = [];
    $metadata = $this->entityManager->getClassMetadata($object::class);
    foreach (array_keys($this->cascadeFields($metadata->name)) as $field)
    {
      $value = $metadata->getFieldValue($object, $field);
      foreach (is_iterable($value) ? $value : [$value] as $target)
      {
        if (\is_object($target))
        {
          $cascaded[] = $target;
        }
      }
    }

    return array_values(array_filter($cascaded, fn (object $target): bool => $target !== $object && $this->isTrashable($target)));
  }

  /**
   * cascadeFields
   * The associations of a class that delete their target with the object: field => class. The inverse sides are read as
   * inbound references.
   *
   * @param class-string $class
   *
   * @return array<string, class-string>
   */
  public function cascadeFields(string $class): array
  {
    $fields = [];
    foreach ($this->entityManager->getClassMetadata($class)->associationMappings as $field => $association)
    {
      if ($association->isCascadeRemove() && ($association->isToOneOwningSide() || $association->isManyToMany()))
      {
        $fields[$field] = $association->targetEntity;
      }
    }

    return $fields;
  }

  /**
   * blockers
   * The entities that forbid the deletion of an object, those of the group left out.
   *
   * @param object       $object
   * @param list<object> $group  objects deleted together
   *
   * @return array<class-string, int> number of entities by class
   */
  public function blockers(object $object, array $group): array
  {
    $blockers = [];
    foreach ($this->inbound($object::class) as $reference)
    {
      if (ReferenceType::Restrict !== $reference->type)
      {
        continue;
      }
      $count = (int) $this->entityManager->createQueryBuilder()
        ->select("COUNT(IDENTITY(source.{$reference->field}))")
        ->from($reference->class, 'source')
        ->where("source.{$reference->field} = :object")
        ->setParameter('object', $object)
        ->getQuery()
        ->getSingleScalarResult();
      foreach ($group as $member)
      {
        if ($member instanceof $reference->class && $this->entityManager->getClassMetadata($member::class)->getFieldValue($member, $reference->field) === $object)
        {
          --$count;
        }
      }
      if ($count > 0)
      {
        $blockers[$reference->class] = ($blockers[$reference->class] ?? 0) + $count;
      }
    }

    return $blockers;
  }

  /**
   * nullable
   * The entities whose reference to an object is set to null by its deletion, those of the group left out. They are all
   * loaded: a tag used by thousands of entities takes time and memory.
   *
   * @param object       $object
   * @param list<object> $group  objects deleted together
   *
   * @return list<array{object: object, field: string}>
   */
  public function nullable(object $object, array $group): array
  {
    $nullable = [];
    foreach ($this->inbound($object::class) as $reference)
    {
      foreach (ReferenceType::SetNull === $reference->type ? $this->select($reference, $object) : [] as $source)
      {
        if (!\in_array($source, $group, true))
        {
          $nullable[] = ['object' => $source, 'field' => $reference->field];
        }
      }
    }

    return $nullable;
  }

  /**
   * targets
   * The trashable objects that an object references (associations to one).
   *
   * @param object $object
   *
   * @return list<object>
   */
  public function targets(object $object): array
  {
    $targets = [];
    $metadata = $this->entityManager->getClassMetadata($object::class);
    foreach ($metadata->associationMappings as $field => $association)
    {
      $target = $association->isToOneOwningSide() ? $metadata->getFieldValue($object, $field) : null;
      if (\is_object($target) && $target !== $object && $this->isTrashable($target))
      {
        $targets[] = $target;
      }
    }

    return $targets;
  }

  /**
   * select
   * The entities with a reference to an object.
   *
   * @param InboundReference $reference
   * @param object           $object
   *
   * @return list<object>
   */
  private function select(InboundReference $reference, object $object): array
  {
    /** @var list<object> $sources */
    $sources = $this->entityManager->createQueryBuilder()
      ->select('source')
      ->from($reference->class, 'source')
      ->where("source.{$reference->field} = :object")
      ->setParameter('object', $object)
      ->getQuery()
      ->getResult();

    return array_values(array_filter($sources, static fn (object $source): bool => $source !== $object));
  }

  /**
   * inbound
   * The associations to one of all the entities to a class.
   *
   * @param class-string $class
   *
   * @return list<InboundReference>
   */
  public function inbound(string $class): array
  {
    $class = $this->entityManager->getClassMetadata($class)->name;
    if (isset($this->inbound[$class]))
    {
      return $this->inbound[$class];
    }
    $references = [];
    foreach ($this->entityManager->getMetadataFactory()->getAllMetadata() as $metadata)
    {
      if ($metadata->isMappedSuperclass || $metadata->isEmbeddedClass)
      {
        continue;
      }
      foreach ($metadata->associationMappings as $field => $association)
      {
        // An association inherited from another entity is read once, with this entity
        if (!$association instanceof ToOneOwningSideMapping || null !== $association->inherited || !is_a($class, $association->targetEntity, true) || $this->isTranslation($metadata, $field, $class))
        {
          continue;
        }
        $references[] = new InboundReference($metadata->name, $field, $this->type($association), $this->hasTrashable($metadata));
      }
    }

    return $this->inbound[$class] = $references;
  }

  /**
   * hasTrashable
   * The entity, or one of the classes of its hierarchy, can go to the trash.
   *
   * @param ClassMetadata<object> $metadata
   *
   * @return bool
   */
  private function hasTrashable(ClassMetadata $metadata): bool
  {
    return array_any([$metadata->name, ...$metadata->subClasses], $this->isTrashable(...));
  }

  /**
   * type
   *
   * @param ToOneOwningSideMapping $association
   *
   * @return ReferenceType
   */
  private function type(ToOneOwningSideMapping $association): ReferenceType
  {
    $joinColumn = $association->joinColumns[0];
    $onDelete = strtoupper((string) $joinColumn->onDelete);
    $inverse = null !== $association->inversedBy ? $this->entityManager->getClassMetadata($association->targetEntity)->getAssociationMapping($association->inversedBy) : null;

    return match (true)
    {
      'CASCADE' === $onDelete, true === $inverse?->isCascadeRemove() => ReferenceType::Cascade,
      'SET NULL' === $onDelete && false !== $joinColumn->nullable => ReferenceType::SetNull,
      default => ReferenceType::Restrict,
    };
  }

  /**
   * isTranslation
   * The association of a translation to the object it translates.
   *
   * @param ClassMetadata<object> $metadata
   * @param string                $field
   * @param class-string          $class    class of the object
   *
   * @return bool
   */
  private function isTranslation(ClassMetadata $metadata, string $field, string $class): bool
  {
    return 'master' === $field
      && is_a($metadata->name, TranslateChildInterface::class, true)
      && is_a($class, TranslateMasterInterface::class, true);
  }
}
