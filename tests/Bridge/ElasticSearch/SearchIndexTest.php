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

namespace Austral\TrashBundle\Tests\Bridge\ElasticSearch;

use Austral\ElasticSearchBundle\Event\ElasticSearchSelectObjectsEvent;
use Austral\ElasticSearchBundle\Model\ObjectToHydrate;
use Austral\TrashBundle\Tests\Fixtures\Catalog\Article;
use Austral\TrashBundle\Tests\Fixtures\CoreKernel;
use Austral\TrashBundle\Tests\Fixtures\RecordingElasticSearch;
use Austral\TrashBundle\Tests\TrashTestCase;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

/**
 * The objects in the trash are not found by the search of the site.
 */
final class SearchIndexTest extends TrashTestCase
{
  protected function setUp(): void
  {
    $this->launch(true);
  }

  public function testTheObjectLeavesTheIndexThenComesBack(): void
  {
    $child = new Article('child');
    $child->parent = $article = new Article('a');
    $this->save($article, $child);
    $this->index()->calls = [];

    $item = $this->trash->trash($article);
    self::assertSame(['delete a', 'delete child'], $this->index()->calls);

    $this->index()->calls = [];
    $this->trash->restore($item);
    self::assertSame(['index a', 'index child'], $this->index()->calls);
  }

  /**
   * The index disabled in the configuration: nothing is sent.
   */
  public function testTheSearchDisabled(): void
  {
    $this->tearDown();
    $this->launch(false);
    $this->save($article = new Article('a'));
    $this->index()->calls = [];

    $this->trash->restore($this->trash->trash($article));

    self::assertSame([], $this->index()->calls);
  }

  /**
   * The object already loaded, given to the index by the listener of another object.
   */
  public function testTheObjectsToIndex(): void
  {
    $this->save($article = new Article('a'), $other = new Article('b'));
    $this->trash->trash($article);
    $event = new ElasticSearchSelectObjectsEvent(Article::class);
    $event->setObjects([$article, $other]);

    $dispatcher = $this->kernel->getContainer()->get('event_dispatcher');
    self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
    $dispatcher->dispatch($event, ElasticSearchSelectObjectsEvent::EVENT_OBJECTS);

    self::assertSame(['b'], array_values(array_map(static fn (ObjectToHydrate $object): string => $object->getObject()->getId(), $event->getObjectsToHydrate())));
  }

  private function launch(bool $enabled): void
  {
    $this->start(new CoreKernel(search: $enabled));
  }

  private function index(): RecordingElasticSearch
  {
    $index = $this->kernel->getContainer()->get('austral.elastic_search');
    self::assertInstanceOf(RecordingElasticSearch::class, $index);

    return $index;
  }
}
