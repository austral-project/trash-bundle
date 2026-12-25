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

/**
 * Austral Reference Type.
 *
 * What the deletion of an object does to an entity that references it (association to one).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
enum ReferenceType
{
  /**
   * The entity is deleted with the object (onDelete: CASCADE, or cascade "remove" of the object).
   */
  case Cascade;

  /**
   * The reference is set to null (nullable, onDelete: SET NULL).
   */
  case SetNull;

  /**
   * The object cannot be deleted.
   */
  case Restrict;
}
