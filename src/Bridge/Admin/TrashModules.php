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

namespace Austral\TrashBundle\Bridge\Admin;

use Austral\AdminBundle\Module\Module;
use Austral\TrashBundle\Trash\TrashManager;

/**
 * Austral Trash Modules.
 *
 * The modules of the admin whose deletions go to the trash: those whose entity can go to the trash
 * (TrashableInterface), chosen by their paths in "austral_trash.modules", when "austral_trash.enabled" is true.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class TrashModules
{
  /**
   * TrashModules constructor
   *
   * @param TrashManager $trash
   * @param bool         $enabled austral_trash.enabled
   * @param list<string> $include paths, their children too; empty: every module
   * @param list<string> $exclude paths, their children too
   */
  public function __construct(
    private readonly TrashManager $trash,
    private readonly bool $enabled,
    private readonly array $include,
    private readonly array $exclude,
  ) {
  }

  /**
   * isEnabled
   *
   * @param Module $module
   *
   * @return bool
   */
  public function isEnabled(Module $module): bool
  {
    $class = $module->getEntityClass();

    return $this->enabled
      && null !== $class
      && ([] === $this->include || $this->matches($module->getPath(), $this->include))
      && !$this->matches($module->getPath(), $this->exclude)
      && $this->trash->supports($class);
  }

  /**
   * getPaths
   * The paths of the configuration, included and excluded.
   *
   * @return list<string>
   */
  public function getPaths(): array
  {
    return array_values(array_unique([...$this->include, ...$this->exclude]));
  }

  /**
   * matches
   *
   * @param string       $path
   * @param list<string> $parents
   *
   * @return bool
   */
  private function matches(string $path, array $parents): bool
  {
    foreach ($parents as $parent)
    {
      if (str_starts_with("{$path}/", trim($parent, '/').'/'))
      {
        return true;
      }
    }

    return false;
  }
}
