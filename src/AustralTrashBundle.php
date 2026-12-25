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

namespace Austral\TrashBundle;

use Austral\TrashBundle\DependencyInjection\Compiler\CacheResultKeyPass;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Bundle\Bundle;

/**
 * Austral Trash Bundle.
 *
 * Its resources follow the structure recommended by Symfony, at the root of the package: config/ and translations/.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class AustralTrashBundle extends Bundle
{
  /**
   * {@inheritDoc}
   */
  public function build(ContainerBuilder $container): void
  {
    parent::build($container);
    // After ResultKeyPass of cache-bundle (priority 0), whatever the order of the bundles
    $container->addCompilerPass(new CacheResultKeyPass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, -10);
  }

  /**
   * {@inheritDoc}
   */
  public function getPath(): string
  {
    // Modern structure: config/ and translations/ are at the root of the bundle
    return \dirname(__DIR__);
  }
}
