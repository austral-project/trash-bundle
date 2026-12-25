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
 * Austral Inbound Reference.
 *
 * An association to one of an entity to the class of an object, read in the metadata of Doctrine.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class InboundReference
{
  /**
   * InboundReference constructor
   *
   * @param class-string  $class     entity with the association
   * @param string        $field     its association
   * @param ReferenceType $type
   * @param bool          $trashable the entity, or a class of its hierarchy, can go to the trash
   */
  public function __construct(
    public string $class,
    public string $field,
    public ReferenceType $type,
    public bool $trashable = false,
  ) {
  }
}
