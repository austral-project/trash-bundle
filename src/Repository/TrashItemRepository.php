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

namespace Austral\TrashBundle\Repository;

use Austral\EntityBundle\Repository\EntityRepository;
use Austral\TrashBundle\Entity\Interfaces\TrashItemInterface;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\QueryBuilder;

/**
 * Austral Trash Item Repository.
 *
 * @extends EntityRepository<TrashItemInterface>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class TrashItemRepository extends EntityRepository
{
  /**
   * countDeletedBefore
   * The objects deleted before a date, those put in the trash with another one left out.
   *
   * @param \DateTimeImmutable $before
   *
   * @return int
   */
  public function countDeletedBefore(\DateTimeImmutable $before): int
  {
    return (int) $this->deletedBefore($before)->select('COUNT(root.id)')->getQuery()->getSingleScalarResult();
  }

  /**
   * selectIdsDeletedBefore
   * The ids of their items, the oldest first.
   *
   * @param \DateTimeImmutable $before
   *
   * @return list<string>
   */
  public function selectIdsDeletedBefore(\DateTimeImmutable $before): array
  {
    $ids = $this->deletedBefore($before)
      ->select('root.id')
      ->orderBy('root.deletedAt', 'ASC')
      ->getQuery()
      ->getSingleColumnResult();

    return array_values(array_map(strval(...), $ids));
  }

  /**
   * selectModules
   * The paths of the modules with objects in the trash.
   *
   * @return list<string>
   */
  public function selectModules(): array
  {
    $modules = $this->createQueryBuilder('root')
      ->select('DISTINCT root.module')
      ->where('root.module IS NOT NULL')
      ->orderBy('root.module', 'ASC')
      ->getQuery()
      ->getSingleColumnResult();

    return array_values(array_map(strval(...), $modules));
  }

  /**
   * deletedBefore
   *
   * @param \DateTimeImmutable $before
   *
   * @return QueryBuilder
   */
  private function deletedBefore(\DateTimeImmutable $before): QueryBuilder
  {
    return $this->createQueryBuilder('root')
      ->where('root.parentItem IS NULL')
      ->andWhere('root.deletedAt < :before')
      ->setParameter('before', $before, Types::DATETIME_IMMUTABLE);
  }
}
