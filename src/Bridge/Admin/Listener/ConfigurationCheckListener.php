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

namespace Austral\TrashBundle\Bridge\Admin\Listener;

use Austral\AdminBundle\Configuration\ConfigurationCheck;
use Austral\AdminBundle\Event\ConfigurationCheckEvent;
use Austral\AdminBundle\Module\ModuleRegistry;
use Austral\TrashBundle\Bridge\Admin\TrashModules;
use Austral\TrashBundle\EntityManager\TrashItemEntityManager;
use Austral\TrashBundle\Filter\FilterScope;

/**
 * Austral Configuration Check Listener (austral.admin.configuration_check).
 *
 * The checks of trash-bundle on the configuration page of the admin: the trash is enabled, the filter of Doctrine hides
 * its objects, its table can be read, the paths of the modules exist, and the number of objects in the trash (a warning
 * when the trash is disabled: they stay hidden).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ConfigurationCheckListener
{
  public const string CATEGORY = 'trash';

  /**
   * ConfigurationCheckListener constructor
   *
   * @param TrashItemEntityManager $items
   * @param FilterScope            $scope
   * @param TrashModules           $modules
   * @param ModuleRegistry         $registry
   * @param bool                   $enabled  austral_trash.enabled
   */
  public function __construct(
    private readonly TrashItemEntityManager $items,
    private readonly FilterScope $scope,
    private readonly TrashModules $modules,
    private readonly ModuleRegistry $registry,
    private readonly bool $enabled,
  ) {
  }

  /**
   * __invoke
   *
   * @param ConfigurationCheckEvent $event
   *
   * @return void
   */
  public function __invoke(ConfigurationCheckEvent $event): void
  {
    $event
      ->add(ConfigurationCheck::check(self::CATEGORY, 'trash_enabled', $this->enabled, 'trash.configuration.enabled.entitled', 'trash.configuration.enabled.description'))
      ->add(ConfigurationCheck::check(self::CATEGORY, 'trash_filter', $this->scope->isFiltered(), 'trash.configuration.filter.entitled', 'trash.configuration.filter.description', ConfigurationCheck::STATUS_ERROR));
    $unknown = array_values(array_filter($this->modules->getPaths(), fn (string $path): bool => !$this->registry->has(trim($path, '/'))));
    if ([] !== $unknown)
    {
      $event->add(new ConfigurationCheck(self::CATEGORY, 'trash_modules', ConfigurationCheck::STATUS_WARNING, 'trash.configuration.modules.entitled', 'trash.configuration.modules.description', $unknown));
    }
    try
    {
      $count = $this->items->countAll();
    }
    catch (\Throwable)
    {
      $event->add(new ConfigurationCheck(self::CATEGORY, 'trash_table', ConfigurationCheck::STATUS_ERROR, 'trash.configuration.table.entitled', 'trash.configuration.table.description'));

      return;
    }
    $hidden = !$this->enabled && $count > 0;
    $event->add(new ConfigurationCheck(self::CATEGORY, 'trash_items', $hidden ? ConfigurationCheck::STATUS_WARNING : ConfigurationCheck::STATUS_INFO, 'trash.configuration.items.entitled', $hidden ? 'trash.configuration.items.hidden' : 'trash.configuration.items.description', (string) $count));
  }
}
