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

use Austral\Contracts\Entity\EntityInterface;
use Austral\EntityBundle\EntityManager\EntityManager;
use Austral\TrashBundle\Entity\Interfaces\TrashItemInterface;
use Austral\TrashBundle\Event\TrashEvent;
use Austral\TrashBundle\Event\TrashEvents;
use Austral\TrashBundle\Exception\TrashRefusedException;
use Austral\TrashBundle\Filter\FilterScope;
use Austral\TrashBundle\Filter\ObjectIdentifier;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Psr\Clock\ClockInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

/**
 * Austral Trash Manager.
 *
 * Puts the objects in the trash, restores them and deletes them permanently.
 *
 * An object goes to the trash when its class implements TrashableInterface: nothing changes in its table, an item is
 * added to the trash and TrashFilter hides the object from every query. What a real deletion would do to the entities
 * linked to it is done too, in the same transaction:
 *   - the trashable objects deleted with it (onDelete: CASCADE, cascade "remove") go to the trash with it, and are
 *     restored or deleted with it; those that are not trashable do not change;
 *   - the nullable references "SET NULL" are set to null, and given back when it is restored, if still null;
 *   - any other reference of a live entity refuses the trash (TrashRefusedException): the entity would lead to an
 *     object that cannot be loaded.
 *
 * Limits:
 *   - an object in the trash keeps its unique values in the database (a key, the path of its URL...): they cannot be
 *     given to another object until it is deleted permanently, and a validator does not see it (UniqueEntity reads
 *     through the filter): the database refuses the duplicate;
 *   - the object stays in the memory of the entity manager until clear(): the queries do not give it any more, but
 *     find() does during the same request;
 *   - the objects of the default entity manager only, with one identifier: string, GUID or integer;
 *   - the objects that follow another one do it as in a real deletion: neither the rights of the user on them nor the
 *     modules of the configuration are checked;
 *   - the public files of an object in the trash are still served at their URL: they are deleted with it, by the
 *     permanent deletion;
 *   - every entity with a reference "SET NULL" to the object is loaded to change it.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class TrashManager
{
  /**
   * TrashManager constructor
   *
   * @param ManagerRegistry                  $doctrine
   * @param EntityManagerInterface           $entityManager default entity manager
   * @param EventDispatcherInterface         $dispatcher
   * @param ReferenceInspector               $references
   * @param FilterScope                      $scope
   * @param CurrentUser                      $currentUser
   * @param class-string<TrashItemInterface> $itemClass
   * @param ClockInterface|null              $clock
   */
  public function __construct(
    private readonly ManagerRegistry $doctrine,
    private readonly EntityManagerInterface $entityManager,
    private readonly EventDispatcherInterface $dispatcher,
    private readonly ReferenceInspector $references,
    private readonly FilterScope $scope,
    private readonly CurrentUser $currentUser,
    private readonly string $itemClass,
    private readonly ?ClockInterface $clock = null,
  ) {
  }

  /**
   * supports
   * The object, or the objects of the class, can go to the trash.
   *
   * @param object|class-string $objectOrClass
   *
   * @return bool
   */
  public function supports(object|string $objectOrClass): bool
  {
    return $this->references->isTrashable($objectOrClass);
  }

  /**
   * trash
   * Puts an object in the trash, with the objects deleted with it, and saves. An object already in the trash keeps its
   * item.
   *
   * @param object      $object
   * @param string|null $module path of the module of the admin where it is deleted
   *
   * @return TrashItemInterface
   *
   * @throws TrashRefusedException     when a live entity needs the object
   * @throws \InvalidArgumentException when the object cannot go to the trash
   * @throws \LogicException           when the filter of the trash is not enabled
   */
  public function trash(object $object, ?string $module = null): TrashItemInterface
  {
    if (!$this->supports($object))
    {
      throw new \InvalidArgumentException(\sprintf('The entity "%s" cannot go to the trash: it must implement TrashableInterface, in the default entity manager, with a string, GUID or integer identifier.', $object::class));
    }
    if (null === $this->idOf($object))
    {
      throw new \InvalidArgumentException(\sprintf('The entity "%s" is not saved: it cannot go to the trash.', $object::class));
    }
    if (!$this->scope->isFiltered())
    {
      throw new \LogicException('The Doctrine filter "austral_trash" is not enabled: the objects in the trash would stay visible.');
    }
    if (null !== ($item = $this->getItem($object)))
    {
      return $item;
    }

    $group = $this->group($object);
    foreach ($group as $member)
    {
      $this->assertNotReferenced($member, $group);
    }

    $items = [];
    $this->entityManager->wrapInTransaction(function () use ($group, $module, &$items): void {
      $root = null;
      foreach ($group as $member)
      {
        $item = $this->createItem($member, $root, null === $root ? $module : null);
        $root ??= $item;
        $items[] = $item;
        $this->unlink($item, $member, $group);
        $this->dispatcher->dispatch(new TrashEvent($item, $member), TrashEvents::TRASHING);
      }
    });
    foreach ($items as $index => $item)
    {
      $this->dispatcher->dispatch(new TrashEvent($item, $group[$index]), TrashEvents::TRASHED);
    }

    return $items[0];
  }

  /**
   * restore
   * Restores an object, with those put in the trash with it and their links, and saves.
   *
   * @param TrashItemInterface $item
   *
   * @return object The object restored
   *
   * @throws TrashRefusedException when the object does not exist any more, or needs an object still in the trash
   */
  public function restore(TrashItemInterface $item): object
  {
    $item = $this->refresh($item) ?? throw $this->missing($item);
    $items = [];
    $objects = [];
    foreach ([$item, ...$this->childrenOf($item)] as $member)
    {
      $object = $this->getObject($member);
      if (null === $object && $member === $item)
      {
        throw $this->missing($item);
      }
      $items[] = $member;
      $objects[] = $object;
    }
    foreach (array_filter($objects) as $object)
    {
      $this->assertTargetsRestored($object, $item, $items);
    }

    $this->entityManager->wrapInTransaction(function () use ($items, $objects): void {
      foreach ($items as $index => $member)
      {
        // An object gone from the database in the meantime: only its item is removed
        if (null !== ($object = $objects[$index]))
        {
          $this->relink($member, $object);
          $this->dispatcher->dispatch(new TrashEvent($member, $object), TrashEvents::RESTORING);
        }
        $this->entityManager->remove($member);
      }
    });
    foreach ($items as $index => $member)
    {
      if (null !== $objects[$index])
      {
        $this->dispatcher->dispatch(new TrashEvent($member, $objects[$index]), TrashEvents::RESTORED);
      }
    }

    /* @var object */
    return $objects[0];
  }

  /**
   * purge
   * Deletes an object permanently, with those put in the trash with it, by the entity manager of Austral (its events,
   * the cascades and the files). An object already gone from the database: its item is removed. Nothing changes when
   * the deletion is refused.
   *
   * @param TrashItemInterface $item An item already removed (purged with another one) is ignored
   *
   * @return void
   *
   * @throws TrashRefusedException when an entity needs the object, or when the database refuses the deletion
   */
  public function purge(TrashItemInterface $item): void
  {
    if (null === ($item = $this->refresh($item)))
    {
      return;
    }
    $label = $item->getLabel();
    $this->scope->withTrash(function () use ($item, $label): void {
      [$items, $objects] = $this->purgeGroup($item);
      $group = array_values(array_filter($objects));
      foreach ($group as $object)
      {
        $this->assertNotReferenced($object, $group);
      }
      try
      {
        $this->delete($items, $objects);
      }
      catch (\Throwable $exception)
      {
        $this->resetEntityManager();

        throw new TrashRefusedException(\sprintf('"%s" cannot be deleted permanently: %s', $label, $exception->getMessage()), 'trash.refused.failed', ['%label%' => $label], $exception);
      }
      foreach ($items as $index => $member)
      {
        $this->dispatcher->dispatch(new TrashEvent($member, $objects[$index]), TrashEvents::PURGED);
      }
    });
  }

  /**
   * getItem
   * The item of an object, null when it is not in the trash.
   *
   * @param object $object
   *
   * @return TrashItemInterface|null
   */
  public function getItem(object $object): ?TrashItemInterface
  {
    $id = $this->supports($object) ? $this->idOf($object) : null;

    return null === $id ? null : $this->entityManager->getRepository($this->itemClass)->findOneBy([
      'objectClass' => $this->entityManager->getClassMetadata($object::class)->rootEntityName,
      'objectId' => $id,
    ]);
  }

  /**
   * isTrashed
   *
   * @param object $object
   *
   * @return bool
   */
  public function isTrashed(object $object): bool
  {
    return null !== $this->getItem($object);
  }

  /**
   * getObject
   * The object of an item, hidden from the other queries; null when it is not in the database any more.
   *
   * @param TrashItemInterface $item
   *
   * @return object|null
   */
  public function getObject(TrashItemInterface $item): ?object
  {
    $class = $item->getObjectClass();
    if (!class_exists($class) || $this->entityManager->getMetadataFactory()->isTransient($class))
    {
      return null;
    }

    return $this->scope->withTrash(fn (): ?object => $this->entityManager->find($class, $item->getObjectId()));
  }

  /**
   * trashedIds
   * The identifiers of the objects of a class that are in the trash, among those given: one query.
   *
   * @param class-string $class
   * @param list<string> $ids
   *
   * @return list<string>
   */
  public function trashedIds(string $class, array $ids): array
  {
    if ([] === $ids || !$this->supports($class))
    {
      return [];
    }
    $trashed = $this->entityManager->createQueryBuilder()
      ->select('item.objectId')
      ->from($this->itemClass, 'item')
      ->where('item.objectClass = :class')
      ->andWhere('item.objectId IN (:ids)')
      ->setParameter('class', $this->entityManager->getClassMetadata($class)->rootEntityName)
      ->setParameter('ids', $ids)
      ->getQuery()
      ->getSingleColumnResult();

    return array_values(array_map(strval(...), $trashed));
  }

  /**
   * preload
   * Loads the objects of items in one query by class: getObject() then gives them without query, as long as something
   * keeps them (the entity manager, until clear()).
   *
   * @param list<TrashItemInterface> $items
   *
   * @return void
   */
  public function preload(array $items): void
  {
    $ids = [];
    foreach ($items as $item)
    {
      $class = $item->getObjectClass();
      if (class_exists($class) && !$this->entityManager->getMetadataFactory()->isTransient($class) && false === $this->entityManager->getUnitOfWork()->tryGetById($item->getObjectId(), $class))
      {
        $ids[$class][] = $item->getObjectId();
      }
    }
    foreach ($ids as $class => $classIds)
    {
      $identifier = $this->entityManager->getClassMetadata($class)->getSingleIdentifierFieldName();
      $this->scope->withTrash(fn (): array => $this->entityManager->getRepository($class)->findBy([$identifier => $classIds]));
    }
  }

  /**
   * group
   * An object and the trashable objects deleted with it, by level: those already in the trash keep their own item.
   *
   * @param object $object
   *
   * @return non-empty-list<object>
   */
  private function group(object $object): array
  {
    $group = [$object];
    for ($index = 0; $index < \count($group); ++$index)
    {
      // The query of the dependents does not see those in the trash
      $dependents = [
        ...$this->references->dependents($group[$index]),
        ...array_filter($this->references->cascaded($group[$index]), fn (object $cascaded): bool => !$this->isTrashed($cascaded)),
      ];
      foreach ($dependents as $dependent)
      {
        if (!\in_array($dependent, $group, true))
        {
          $group[] = $dependent;
        }
      }
    }

    return $group;
  }

  /**
   * purgeGroup
   * The items deleted with an item, and their objects: those of its group, then the objects that the deletion takes
   * with them, put in the trash before. An object out of the trash is never deleted.
   *
   * @param TrashItemInterface $item
   *
   * @return array{0: list<TrashItemInterface>, 1: list<object|null>}
   *
   * @throws TrashRefusedException when the deletion would take an object out of the trash
   */
  private function purgeGroup(TrashItemInterface $item): array
  {
    $items = [$item, ...$this->childrenOf($item)];
    $objects = [];
    for ($index = 0; $index < \count($items); ++$index)
    {
      $objects[$index] = $object = $this->getObject($items[$index]);
      foreach (null !== $object ? [...$this->references->dependents($object), ...$this->references->cascaded($object)] : [] as $dependent)
      {
        $dependentItem = $this->getItem($dependent) ?? throw $this->referenced($object, [$dependent::class => 1]);
        if (!\in_array($dependentItem, $items, true))
        {
          array_push($items, $dependentItem, ...array_filter($this->childrenOf($dependentItem), static fn (TrashItemInterface $child): bool => !\in_array($child, $items, true)));
        }
      }
    }

    return [$items, array_values($objects)];
  }

  /**
   * delete
   * Doctrine orders the deletions of a flush: the entities that reference the others first.
   *
   * @param list<TrashItemInterface> $items
   * @param list<object|null>        $objects
   *
   * @return void
   */
  private function delete(array $items, array $objects): void
  {
    $australEntityManager = new EntityManager($this->entityManager, $this->dispatcher, $items[0]->getObjectClass());
    foreach (array_reverse($items, true) as $index => $item)
    {
      $object = $objects[$index];
      if ($object instanceof EntityInterface)
      {
        $australEntityManager->delete($object, false);
      }
      elseif (null !== $object)
      {
        $this->entityManager->remove($object);
      }
      $this->entityManager->remove($item);
    }
    $australEntityManager->flush();
  }

  /**
   * createItem
   *
   * @param object                  $object
   * @param TrashItemInterface|null $parentItem
   * @param string|null             $module
   *
   * @return TrashItemInterface
   */
  private function createItem(object $object, ?TrashItemInterface $parentItem, ?string $module): TrashItemInterface
  {
    $metadata = $this->entityManager->getClassMetadata($object::class);
    $id = (string) $this->idOf($object);
    $label = $object instanceof \Stringable ? trim((string) $object) : '';
    $item = new ($this->itemClass)();
    $item
      ->setObjectClass($metadata->rootEntityName)
      ->setObjectId($id)
      ->setModule($module)
      ->setLabel('' !== $label ? $label : "{$metadata->getReflectionClass()->getShortName()} {$id}")
      ->setDeletedAt($parentItem?->getDeletedAt() ?? $this->clock?->now() ?? new \DateTimeImmutable())
      ->setDeletedBy($this->currentUser->getId(), $this->currentUser->getName())
      ->setParentItem($parentItem);
    $this->entityManager->persist($item);

    return $item;
  }

  /**
   * unlink
   * The references "SET NULL" to an object, those of the objects in the trash too, are set to null and kept in its item.
   *
   * @param TrashItemInterface $item
   * @param object             $object
   * @param list<object>       $group
   *
   * @return void
   */
  private function unlink(TrashItemInterface $item, object $object, array $group): void
  {
    $references = [];
    foreach ($this->scope->withTrash(fn (): array => $this->references->nullable($object, $group)) as $reference)
    {
      $metadata = $this->entityManager->getClassMetadata($reference['object']::class);
      if (ObjectIdentifier::isSupported($metadata) && null !== ($id = ObjectIdentifier::of($reference['object'], $metadata)))
      {
        $references[] = ['class' => $metadata->name, 'id' => $id, 'field' => $reference['field']];
      }
      $metadata->setFieldValue($reference['object'], $reference['field'], null);
    }
    $item->setReferences($references);
  }

  /**
   * relink
   * Gives an object back to the entities that referenced it, when their reference is still null.
   *
   * @param TrashItemInterface $item
   * @param object             $object
   *
   * @return void
   */
  private function relink(TrashItemInterface $item, object $object): void
  {
    foreach ($item->getReferences() as $reference)
    {
      if (!class_exists($reference['class']) || $this->entityManager->getMetadataFactory()->isTransient($reference['class']))
      {
        continue;
      }
      $source = $this->scope->withTrash(fn (): ?object => $this->entityManager->find($reference['class'], $reference['id']));
      $metadata = $this->entityManager->getClassMetadata($reference['class']);
      if (null !== $source && $metadata->hasAssociation($reference['field']) && null === $metadata->getFieldValue($source, $reference['field']))
      {
        $metadata->setFieldValue($source, $reference['field'], $object);
      }
    }
  }

  /**
   * assertNotReferenced
   *
   * @param object       $object
   * @param list<object> $group
   *
   * @return void
   *
   * @throws TrashRefusedException when an entity out of the group needs the object
   */
  private function assertNotReferenced(object $object, array $group): void
  {
    $blockers = $this->references->blockers($object, $group);
    if ([] !== $blockers)
    {
      throw $this->referenced($object, $blockers);
    }
  }

  /**
   * assertTargetsRestored
   *
   * @param object                   $object
   * @param TrashItemInterface       $item   item restored
   * @param list<TrashItemInterface> $items  items restored with it
   *
   * @return void
   *
   * @throws TrashRefusedException when the object references another one that stays in the trash
   */
  private function assertTargetsRestored(object $object, TrashItemInterface $item, array $items): void
  {
    foreach ($this->references->targets($object) as $target)
    {
      $targetItem = $this->getItem($target);
      if (null !== $targetItem && !\in_array($targetItem, $items, true))
      {
        throw new TrashRefusedException(\sprintf('"%s" cannot be restored: it needs "%s", still in the trash.', $item->getLabel(), $targetItem->getLabel()), 'trash.refused.parent', ['%label%' => $item->getLabel(), '%parent%' => $targetItem->getLabel()]);
      }
    }
  }

  /**
   * childrenOf
   *
   * @param TrashItemInterface $item
   *
   * @return list<TrashItemInterface>
   */
  private function childrenOf(TrashItemInterface $item): array
  {
    return $this->entityManager->getRepository($this->itemClass)->findBy(['parentItem' => $item->getId()], ['id' => 'ASC']);
  }

  /**
   * refresh
   * The item as it is in the entity manager, null when it was removed.
   *
   * @param TrashItemInterface $item
   *
   * @return TrashItemInterface|null
   */
  private function refresh(TrashItemInterface $item): ?TrashItemInterface
  {
    return $this->entityManager->find($this->itemClass, $item->getId());
  }

  /**
   * idOf
   *
   * @param object $object
   *
   * @return string|null
   */
  private function idOf(object $object): ?string
  {
    return ObjectIdentifier::of($object, $this->entityManager->getClassMetadata($object::class));
  }

  /**
   * referenced
   *
   * @param object                   $object
   * @param array<class-string, int> $blockers number of entities by class
   *
   * @return TrashRefusedException
   */
  private function referenced(object $object, array $blockers): TrashRefusedException
  {
    $label = $object instanceof \Stringable ? (string) $object : (string) $this->idOf($object);
    $list = TrashRefusedException::listOf($blockers);

    return new TrashRefusedException(\sprintf('"%s" cannot be deleted, it is used by: %s.', $label, $list), 'trash.refused.referenced', ['%label%' => $label, '%references%' => $list]);
  }

  /**
   * missing
   *
   * @param TrashItemInterface $item
   *
   * @return TrashRefusedException
   */
  private function missing(TrashItemInterface $item): TrashRefusedException
  {
    return new TrashRefusedException(\sprintf('"%s" cannot be restored: it does not exist any more.', $item->getLabel()), 'trash.refused.missing', ['%label%' => $item->getLabel()]);
  }

  /**
   * resetEntityManager
   * After a deletion in error: a new entity manager when the database closed this one, otherwise its memory is
   * cleared. The deletions prepared are never done by the next flush.
   *
   * @return void
   */
  private function resetEntityManager(): void
  {
    if ($this->entityManager->isOpen())
    {
      $this->entityManager->clear();

      return;
    }
    $this->doctrine->resetManager();
  }
}
