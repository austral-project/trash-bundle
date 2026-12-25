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

/**
 * Austral Trash Events.
 *
 * Every event is a TrashEvent, dispatched for each object: the one deleted by the user, then those put in the trash
 * with it (TrashEvent::isRoot()).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class TrashEvents
{
  /**
   * An object is about to go to the trash: its item is not saved yet, a bridge can keep data in it
   * (TrashItemInterface::setData()) and change its own entities, saved with it.
   */
  public const string TRASHING = 'austral.trash.trashing';

  /**
   * An object is in the trash, saved.
   */
  public const string TRASHED = 'austral.trash.trashed';

  /**
   * An object is about to be restored: a bridge can change its own entities, saved with it.
   */
  public const string RESTORING = 'austral.trash.restoring';

  /**
   * An object is restored, saved.
   */
  public const string RESTORED = 'austral.trash.restored';

  /**
   * An object of the trash is permanently deleted (without object when it was already gone from the database).
   */
  public const string PURGED = 'austral.trash.purged';
}
