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

namespace Austral\TrashBundle\Purge;

/**
 * Austral Trash Purge Result.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class TrashPurgeResult
{
  /**
   * TrashPurgeResult constructor
   *
   * @param int                   $purged   objects deleted permanently, those put in the trash with them left out
   * @param array<string, string> $failures id of the item => reason, for the objects that stay in the trash
   */
  public function __construct(
    public int $purged,
    public array $failures,
  ) {
  }
}
