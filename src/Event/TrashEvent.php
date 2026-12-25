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

namespace Austral\TrashBundle\Event;

use Austral\TrashBundle\Entity\Interfaces\TrashItemInterface;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Austral Trash Event (TrashEvents).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class TrashEvent extends Event
{
  /**
   * TrashEvent constructor
   *
   * @param TrashItemInterface $item
   * @param object|null        $object Null only for TrashEvents::PURGED, when the object was already gone
   */
  public function __construct(
    public readonly TrashItemInterface $item,
    public readonly ?object $object,
  ) {
  }

  /**
   * isRoot
   * The object is the one deleted by the user, not one put in the trash with it.
   *
   * @return bool
   */
  public function isRoot(): bool
  {
    return null === $this->item->getParentItem();
  }
}
