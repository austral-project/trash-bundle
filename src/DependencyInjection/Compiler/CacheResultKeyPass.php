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

namespace Austral\TrashBundle\DependencyInjection\Compiler;

use Austral\CacheBundle\Listener\EntityCacheListener;
use Austral\TrashBundle\Bridge\Cache\CacheInvalidationListener;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Austral Cache Result Key Pass.
 *
 * Gives the listener of the trash the result keys collected by cache-bundle (ResultKeyPass, run before this pass).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class CacheResultKeyPass implements CompilerPassInterface
{
  /**
   * {@inheritDoc}
   */
  public function process(ContainerBuilder $container): void
  {
    if ($container->hasDefinition(CacheInvalidationListener::class) && $container->hasDefinition(EntityCacheListener::class))
    {
      $resultKeys = $container->getDefinition(EntityCacheListener::class)->getArguments()['$resultKeys'] ?? [];
      $container->getDefinition(CacheInvalidationListener::class)->setArgument('$resultKeys', $resultKeys);
    }
  }
}
