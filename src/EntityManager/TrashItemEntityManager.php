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

namespace Austral\TrashBundle\EntityManager;

use Austral\EntityBundle\EntityManager\EntityManager;
use Austral\TrashBundle\Repository\TrashItemRepository;

/**
 * Austral Trash Item Entity Manager.
 *
 * It reads the items; they are created and removed by the TrashManager only: an item removed alone brings its object
 * back without its links.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @extends EntityManager<object>
 */
class TrashItemEntityManager extends EntityManager
{
  /**
   * {@inheritDoc}
   */
  public function getRepository(?string $entity = null): ?TrashItemRepository
  {
    return $this->repository instanceof TrashItemRepository ? $this->repository : null;
  }
}
