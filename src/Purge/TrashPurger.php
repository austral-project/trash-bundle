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

namespace Austral\TrashBundle\Purge;

use Austral\TrashBundle\Entity\Interfaces\TrashItemInterface;
use Austral\TrashBundle\Exception\TrashRefusedException;
use Austral\TrashBundle\Repository\TrashItemRepository;
use Austral\TrashBundle\Trash\TrashManager;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * Austral Trash Purger.
 *
 * Deletes permanently the objects put in the trash more than X days ago, the oldest first, one by one: an object that
 * cannot be deleted stays in the trash, the others go on.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class TrashPurger
{
  /**
   * Objects deleted before the memory of the entity manager is freed.
   */
  private const int BATCH = 50;

  /**
   * TrashPurger constructor
   *
   * @param TrashManager                     $trash
   * @param EntityManagerInterface           $entityManager
   * @param class-string<TrashItemInterface> $itemClass
   * @param ClockInterface|null              $clock
   */
  public function __construct(
    private readonly TrashManager $trash,
    private readonly EntityManagerInterface $entityManager,
    private readonly string $itemClass,
    private readonly ?ClockInterface $clock = null,
  ) {
  }

  /**
   * count
   * The objects that purge() would delete.
   *
   * @param int $afterDays
   *
   * @return int
   */
  public function count(int $afterDays): int
  {
    return $this->repository()->countDeletedBefore($this->before($afterDays));
  }

  /**
   * purge
   * The entity manager is cleared: the entities loaded before are detached.
   *
   * @param int $afterDays days since the deletion (at least 1)
   *
   * @return TrashPurgeResult
   */
  public function purge(int $afterDays): TrashPurgeResult
  {
    $purged = 0;
    $failures = [];
    foreach (array_chunk($this->repository()->selectIdsDeletedBefore($this->before($afterDays)), self::BATCH) as $ids)
    {
      foreach ($ids as $id)
      {
        // Purged with another one
        if (null === ($item = $this->entityManager->find($this->itemClass, $id)))
        {
          continue;
        }
        try
        {
          $this->trash->purge($item);
          ++$purged;
        }
        catch (TrashRefusedException $exception)
        {
          $failures[$id] = $exception->getMessage();
        }
      }
      $this->entityManager->clear();
    }

    return new TrashPurgeResult($purged, $failures);
  }

  /**
   * before
   *
   * @param int $afterDays
   *
   * @return \DateTimeImmutable
   *
   * @throws \InvalidArgumentException when the number of days is lower than 1
   */
  private function before(int $afterDays): \DateTimeImmutable
  {
    if ($afterDays < 1)
    {
      throw new \InvalidArgumentException('The trash is purged at least 1 day after the deletions.');
    }

    return ($this->clock?->now() ?? new \DateTimeImmutable())->modify("-{$afterDays} days");
  }

  /**
   * repository
   *
   * @return TrashItemRepository
   *
   * @throws \LogicException when the repository of the application is not the one of the bundle
   */
  private function repository(): TrashItemRepository
  {
    $repository = $this->entityManager->getRepository($this->itemClass);
    if (!$repository instanceof TrashItemRepository)
    {
      throw new \LogicException(\sprintf('The repository of the entity "%s" must extend %s.', $this->itemClass, TrashItemRepository::class));
    }

    return $repository;
  }
}
