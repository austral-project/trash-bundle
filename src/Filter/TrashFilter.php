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

namespace Austral\TrashBundle\Filter;

use Austral\Contracts\Trash\TrashableInterface;
use Austral\TrashBundle\Entity\TrashItem;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Query\Filter\SQLFilter;

/**
 * Austral Trash Filter.
 *
 * Hides the objects in the trash from every query of Doctrine, on the site as in the admin: DQL, find(), collections,
 * joins and loading of an association. Always enabled (AustralTrashExtension::prepend()); only the entities
 * implementing TrashableInterface are filtered, the SQL of the others does not change.
 *
 * Not filtered: the SQL written by hand, the objects already loaded by the entity manager (find() gives the object of
 * its memory, until clear()), the results kept in a cache, and a query on the entity of the translations without join on
 * the object translated: the translations are not in the trash themselves, join their "master".
 *
 * In a hierarchy of entities, Doctrine gives the root class to the filters, whatever the class of the query: the
 * items keep the root class too.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class TrashFilter extends SQLFilter
{
  public const string NAME = 'austral_trash';

  /**
   * {@inheritDoc}
   */
  public function addFilterConstraint(ClassMetadata $targetEntity, string $targetTableAlias): string
  {
    if (!$this->isTrashable($targetEntity) || !ObjectIdentifier::isSupported($targetEntity))
    {
      return '';
    }
    $connection = $this->getConnection();

    // The name of the class is quoted by the connection: the backslash is an escape character on MySQL only
    return \sprintf(
      'NOT EXISTS (SELECT 1 FROM %1$s %2$s_trash WHERE %2$s_trash.object_class = %3$s AND %2$s_trash.object_id = %4$s)',
      TrashItem::TABLE,
      $targetTableAlias,
      $connection->quote($targetEntity->rootEntityName),
      ObjectIdentifier::sql($targetEntity, $targetTableAlias, $connection->getDatabasePlatform()),
    );
  }

  /**
   * isTrashable
   * The entity, or one of the classes of its hierarchy, can go to the trash.
   *
   * @param ClassMetadata<object> $metadata
   *
   * @return bool
   */
  private function isTrashable(ClassMetadata $metadata): bool
  {
    foreach ([$metadata->name, ...$metadata->subClasses] as $class)
    {
      if (is_a($class, TrashableInterface::class, true))
      {
        return true;
      }
    }

    return false;
  }
}
