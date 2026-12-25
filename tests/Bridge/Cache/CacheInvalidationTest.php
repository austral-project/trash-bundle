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

namespace Austral\TrashBundle\Tests\Bridge\Cache;

use Austral\CacheBundle\Cache\CacheTag;
use Austral\CacheBundle\Event\CacheInvalidatedEvent;
use Austral\TrashBundle\Tests\Fixtures\Site\Page;
use Austral\TrashBundle\Tests\Fixtures\SiteKernel;
use Austral\TrashBundle\Tests\TrashTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

/**
 * The caches of an object are invalidated when it goes to the trash and when it comes back: nothing changes in its own
 * table, cache-bundle does not see it.
 */
final class CacheInvalidationTest extends TrashTestCase
{
  /**
   * @var list<CacheInvalidatedEvent>
   */
  private array $events = [];

  protected function setUp(): void
  {
    $this->launch(true);
  }

  public function testTheTrashAndTheRestoration(): void
  {
    $page = $this->doctrine->find(Page::class, 'home');
    self::assertNotNull($page);

    $item = $this->trash->trash($page);
    $this->assertInvalidated($page);

    $this->events = [];
    $this->trash->restore($item);
    $this->assertInvalidated($page);
  }

  /**
   * @return iterable<string, array{bool}>
   */
  public static function caches(): iterable
  {
    yield 'enabled' => [true];
    yield 'disabled' => [false];
  }

  /**
   * The bridge works with the cache disabled too: the listeners of the application (static files, CDN) are told.
   */
  #[DataProvider('caches')]
  public function testTheKeysOfTheApplication(bool $enabled): void
  {
    $this->tearDown();
    $this->launch($enabled);
    $page = $this->doctrine->find(Page::class, 'home');
    self::assertNotNull($page);

    $this->trash->trash($page);

    self::assertNull($this->read(Page::class, 'home'));
    $keys = array_merge(...array_map(static fn (CacheInvalidatedEvent $event): array => $event->getKeys(), $this->events));
    self::assertContains('site.menu', $keys);
  }

  private function assertInvalidated(Page $page): void
  {
    $events = array_values(array_filter($this->events, static fn (CacheInvalidatedEvent $event): bool => [Page::class] === $event->getClasses()));
    self::assertCount(1, $events);
    self::assertSame(CacheTag::forEntity($page), $events[0]->getTags());
    self::assertSame(['site.menu'], $events[0]->getKeys());
  }

  private function launch(bool $cache): void
  {
    $this->events = [];
    $this->start(new SiteKernel($cache));
    $this->save(new Page('home'));
    $dispatcher = $this->kernel->getContainer()->get('event_dispatcher');
    self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
    $dispatcher->addListener(CacheInvalidatedEvent::EVENT_INVALIDATED, function (CacheInvalidatedEvent $event): void {
      $this->events[] = $event;
    });
  }
}
