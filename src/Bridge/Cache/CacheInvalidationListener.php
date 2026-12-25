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

namespace Austral\TrashBundle\Bridge\Cache;

use Austral\CacheBundle\Cache\CacheTag;
use Austral\CacheBundle\Cache\RenderCache;
use Austral\CacheBundle\Cache\ResultCache;
use Austral\CacheBundle\Event\CacheInvalidatedEvent;
use Austral\TrashBundle\Event\TrashEvent;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Austral Cache Invalidation Listener.
 *
 * An object put in the trash or restored is not changed: the listener of cache-bundle, which follows the flushes of
 * Doctrine, does not see it. Once it is saved (TrashEvents::TRASHED and TrashEvents::RESTORED), its renders and the
 * results declared for its class are invalidated as if it had been saved. A permanent deletion is seen by cache-bundle.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class CacheInvalidationListener
{
  /**
   * CacheInvalidationListener constructor
   *
   * @param RenderCache                 $renderCache
   * @param ResultCache                 $resultCache
   * @param EventDispatcherInterface    $dispatcher
   * @param array<string, list<string>> $resultKeys  result keys by class (set by CacheResultKeyPass)
   */
  public function __construct(
    private readonly RenderCache $renderCache,
    private readonly ResultCache $resultCache,
    private readonly EventDispatcherInterface $dispatcher,
    private readonly array $resultKeys = [],
  ) {
  }

  /**
   * __invoke
   *
   * @param TrashEvent $event
   *
   * @return void
   */
  public function __invoke(TrashEvent $event): void
  {
    if (null === $event->object)
    {
      return;
    }
    $class = CacheTag::realClass($event->object);
    $tags = CacheTag::forEntity($event->object);
    $keys = $this->resultKeysOf($class);
    $this->renderCache->invalidateTags($tags);
    $this->resultCache->deleteMultiple($keys);
    $this->dispatcher->dispatch(new CacheInvalidatedEvent([$class], $tags, $keys), CacheInvalidatedEvent::EVENT_INVALIDATED);
  }

  /**
   * resultKeysOf
   *
   * @param class-string $class
   *
   * @return list<string>
   */
  private function resultKeysOf(string $class): array
  {
    $keys = [];
    foreach ($this->resultKeys as $declaredClass => $declaredKeys)
    {
      if (is_a($class, $declaredClass, true))
      {
        array_push($keys, ...$declaredKeys);
      }
    }

    return array_values(array_unique($keys));
  }
}
