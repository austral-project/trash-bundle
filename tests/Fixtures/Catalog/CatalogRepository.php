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

namespace Austral\TrashBundle\Tests\Fixtures\Catalog;

use Austral\Contracts\Entity\EntityInterface;
use Austral\EntityBundle\Repository\EntityRepository;

/**
 * Repository of the entities of the tests (the lists of the admin need a repository of entity-bundle).
 *
 * @extends EntityRepository<EntityInterface<object>>
 */
final class CatalogRepository extends EntityRepository
{
}
