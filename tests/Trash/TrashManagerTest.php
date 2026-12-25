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

namespace Austral\TrashBundle\Tests\Trash;

use Austral\TrashBundle\Event\TrashEvent;
use Austral\TrashBundle\Event\TrashEvents;
use Austral\TrashBundle\Filter\TrashFilter;
use Austral\TrashBundle\Tests\Fixtures\Catalog\Article;
use Austral\TrashBundle\Tests\Fixtures\Catalog\Pin;
use Austral\TrashBundle\Tests\Fixtures\Catalog\Tag;
use Austral\TrashBundle\Tests\TrashTestCase;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

/**
 * An object put in the trash, restored, then deleted permanently.
 */
final class TrashManagerTest extends TrashTestCase
{
  public function testTheItemDescribesTheObject(): void
  {
    $this->save($article = new Article('a', 'The article'));

    $item = $this->trash->trash($article, 'website/articles');

    self::assertSame(Article::class, $item->getObjectClass());
    self::assertSame('a', $item->getObjectId());
    self::assertSame('website/articles', $item->getModule());
    self::assertSame('The article', $item->getLabel());
    self::assertSame('2026-12-01 10:00:00', $item->getDeletedAt()->format('Y-m-d H:i:s'));
    self::assertNull($item->getParentItem());
    self::assertNull($item->getDeletedByName(), 'Nobody is logged in.');
    self::assertTrue($this->trash->isTrashed($article));
  }

  public function testTwiceInTheTrashIsOneItem(): void
  {
    $this->save($article = new Article('a'));

    $item = $this->trash->trash($article, 'articles');

    self::assertSame($item, $this->trash->trash($article, 'other'));
    self::assertCount(1, $this->items());
    self::assertSame('articles', $item->getModule(), 'The first deletion is kept.');
  }

  public function testTheRestoredObjectIsVisibleAgain(): void
  {
    $this->save($article = new Article('a'));
    $item = $this->trash->trash($article);
    $this->doctrine->clear();

    $restored = $this->trash->restore($item);

    self::assertInstanceOf(Article::class, $restored);
    self::assertSame('a', $restored->getId());
    self::assertSame([], $this->items());
    self::assertNotNull($this->read(Article::class, 'a'));
  }

  public function testTheObjectOfAnItemIsReadInTheTrash(): void
  {
    $this->save($article = new Article('a'));
    $item = $this->trash->trash($article);
    $this->doctrine->clear();

    self::assertInstanceOf(Article::class, $this->trash->getObject($item));
    $this->assertFiltered();
  }

  public function testThePurgeDeletesTheObject(): void
  {
    $this->save($article = new Article('a'), new Article('b'));

    $this->trash->purge($this->trash->trash($article));

    self::assertSame([], $this->items());
    self::assertSame(1, $this->rows('article'));
    $this->assertFiltered();
  }

  public function testAnItemAlreadyPurgedIsIgnored(): void
  {
    $this->save($article = new Article('a'));
    $item = $this->trash->trash($article);
    $this->trash->purge($item);

    $this->trash->purge($item);

    self::assertSame([], $this->items());
  }

  public function testThePurgeOfAnObjectGoneFromTheDatabase(): void
  {
    $this->save($article = new Article('a'));
    $item = $this->trash->trash($article);
    $this->doctrine->getConnection()->executeStatement('DELETE FROM article');
    $this->doctrine->clear();

    $this->trash->purge($item);

    self::assertSame([], $this->items());
    $this->assertFiltered();
  }

  public function testAnObjectGoneFromTheDatabaseCannotBeRestored(): void
  {
    $this->save($article = new Article('a'));
    $item = $this->trash->trash($article);
    $this->doctrine->getConnection()->executeStatement('DELETE FROM article');
    $this->doctrine->clear();

    $exception = $this->refused(fn () => $this->trash->restore($item));

    self::assertSame('trash.refused.missing', $exception->getReason());
    self::assertSame(['%label%' => 'A'], $exception->getParameters());
    self::assertCount(1, $this->items());
  }

  public function testAFailedPurgeLeavesTheTrashAsItWas(): void
  {
    $this->save($article = new Article('a'));
    $item = $this->trash->trash($article);
    $this->doctrine->getConnection()->executeStatement("CREATE TRIGGER refuse BEFORE DELETE ON article BEGIN SELECT RAISE(ABORT, 'used elsewhere'); END");

    $exception = $this->refused(fn () => $this->trash->purge($item));

    self::assertSame('trash.refused.failed', $exception->getReason());
    self::assertNotNull($exception->getPrevious());
    self::assertSame(1, $this->rows('article'));
    self::assertSame(1, $this->rows('austral_trash_item'));
    self::assertTrue($this->doctrine->isOpen(), 'The entity manager can still be used.');
    $this->assertFiltered();
  }

  public function testTheEntitiesThatCannotGoToTheTrash(): void
  {
    $this->save($pin = new Pin('p'));

    self::assertFalse($this->trash->supports($pin));
    self::assertFalse($this->trash->supports(\stdClass::class));
    self::assertTrue($this->trash->supports(Article::class));
    self::assertNull($this->trash->getItem($pin));
    $this->expectException(\InvalidArgumentException::class);
    $this->expectExceptionMessage('TrashableInterface');
    $this->trash->trash($pin);
  }

  /**
   * Without its filter, the object would leave the lists of the admin but not the site.
   */
  public function testNoTrashWithoutTheFilter(): void
  {
    $this->save($article = new Article('a'));
    $this->doctrine->getFilters()->disable(TrashFilter::NAME);

    try
    {
      $this->trash->trash($article);
      self::fail('The trash needs its filter.');
    }
    catch (\LogicException $exception)
    {
      self::assertStringContainsString('austral_trash', $exception->getMessage());
    }
    self::assertSame([], $this->items());
  }

  public function testTheEvents(): void
  {
    /** @var \ArrayObject<int, array{string, string, bool, bool}> $events */
    $events = new \ArrayObject();
    $dispatcher = $this->kernel->getContainer()->get('event_dispatcher');
    self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
    foreach ([TrashEvents::TRASHING, TrashEvents::TRASHED, TrashEvents::RESTORING, TrashEvents::RESTORED, TrashEvents::PURGED] as $name)
    {
      $dispatcher->addListener($name, static function (TrashEvent $event) use ($events, $name): void {
        $events->append([$name, $event->item->getLabel(), $event->isRoot(), null !== $event->object]);
      });
    }
    $child = new Article('child');
    $child->parent = $article = new Article('a');
    $this->save($article, $child);

    $this->trash->restore($this->trash->trash($article));
    self::assertSame([
      [TrashEvents::TRASHING, 'A', true, true],
      [TrashEvents::TRASHING, 'Child', false, true],
      [TrashEvents::TRASHED, 'A', true, true],
      [TrashEvents::TRASHED, 'Child', false, true],
      [TrashEvents::RESTORING, 'A', true, true],
      [TrashEvents::RESTORING, 'Child', false, true],
      [TrashEvents::RESTORED, 'A', true, true],
      [TrashEvents::RESTORED, 'Child', false, true],
    ], $events->getArrayCopy());

    $this->trash->purge($this->trash->trash($child));
    self::assertSame([TrashEvents::PURGED, 'Child', true, true], $events[10]);
  }

  /**
   * An exception of a listener before the end of the transaction: the object stays visible.
   */
  public function testAListenerThatFailsCancelsTheTrash(): void
  {
    $this->save($tag = new Tag('t'));
    $dispatcher = $this->kernel->getContainer()->get('event_dispatcher');
    self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
    $dispatcher->addListener(TrashEvents::TRASHING, static fn () => throw new \RuntimeException('Expected.'));

    try
    {
      $this->trash->trash($tag);
      self::fail('The exception must reach the caller.');
    }
    catch (\RuntimeException)
    {
      self::assertSame(0, $this->rows('austral_trash_item'));
      self::assertSame(1, $this->rows('tag'));
    }
  }

  public function testALongLabelIsCut(): void
  {
    $this->save($article = new Article('a', str_repeat('é', 255)));
    $article->name = str_repeat('é', 300);

    self::assertSame(255, mb_strlen($this->trash->trash($article)->getLabel()));
  }
}
