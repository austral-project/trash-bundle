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

use Doctrine\ORM\EntityManagerInterface;

/**
 * Austral Filter Scope.
 *
 * Reads the objects in the trash: the filter is suspended during a function only, and given back even when it fails.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class FilterScope
{
  /**
   * FilterScope constructor
   *
   * @param EntityManagerInterface $entityManager
   */
  public function __construct(private readonly EntityManagerInterface $entityManager)
  {
  }

  /**
   * withTrash
   * Calls a function with the objects of the trash visible. The queries must be executed in the function.
   *
   * @template T
   *
   * @param \Closure(): T $function
   *
   * @return T
   */
  public function withTrash(\Closure $function): mixed
  {
    if (!$this->isFiltered())
    {
      return $function();
    }
    $this->entityManager->getFilters()->suspend(TrashFilter::NAME);
    try
    {
      return $function();
    }
    finally
    {
      // The entity manager may have been reset by the function, with the filter enabled
      if ($this->entityManager->getFilters()->isSuspended(TrashFilter::NAME))
      {
        $this->entityManager->getFilters()->restore(TrashFilter::NAME);
      }
    }
  }

  /**
   * isFiltered
   * The objects in the trash are hidden.
   *
   * @return bool
   */
  public function isFiltered(): bool
  {
    return $this->entityManager->getFilters()->isEnabled(TrashFilter::NAME);
  }
}
