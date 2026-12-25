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

namespace Austral\TrashBundle\Tests\Fixtures\Admin;

use Austral\AdminBundle\Module\Module;
use Austral\AdminBundle\Security\ObjectRightRuleInterface;
use Austral\TrashBundle\Tests\Fixtures\Catalog\Document;
use Doctrine\ORM\QueryBuilder;

/**
 * The editor sees his documents, and deletes only those that are deletable.
 */
final class OwnerRule implements ObjectRightRuleInterface
{
  public const string OWNER = 'editor';

  public function restrict(Module $module, QueryBuilder $queryBuilder, string $rootAlias, string $context): void
  {
    $queryBuilder->andWhere("{$rootAlias}.owner = :owner")->setParameter('owner', self::OWNER);
  }

  public function isGranted(Module $module, string $action, object $object): bool
  {
    return $object instanceof Document && self::OWNER === $object->owner && $object->deletable;
  }
}
