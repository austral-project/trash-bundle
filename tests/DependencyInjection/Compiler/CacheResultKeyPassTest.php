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

namespace Austral\TrashBundle\Tests\DependencyInjection\Compiler;

use Austral\CacheBundle\Listener\EntityCacheListener;
use Austral\TrashBundle\Bridge\Cache\CacheInvalidationListener;
use Austral\TrashBundle\DependencyInjection\Compiler\CacheResultKeyPass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * The result keys declared to cache-bundle are those of the bridge.
 */
final class CacheResultKeyPassTest extends TestCase
{
  public function testTheKeysOfCacheBundle(): void
  {
    $container = new ContainerBuilder();
    $container->register(EntityCacheListener::class)->setArgument('$resultKeys', [\stdClass::class => ['pages']]);
    $container->register(CacheInvalidationListener::class)->setArgument('$resultKeys', []);

    new CacheResultKeyPass()->process($container);

    self::assertSame([\stdClass::class => ['pages']], $container->getDefinition(CacheInvalidationListener::class)->getArgument('$resultKeys'));
  }

  public function testWithoutCacheBundle(): void
  {
    $container = new ContainerBuilder();

    new CacheResultKeyPass()->process($container);

    self::assertFalse($container->hasDefinition(CacheInvalidationListener::class));
  }
}
