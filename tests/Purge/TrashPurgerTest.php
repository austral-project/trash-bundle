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

namespace Austral\TrashBundle\Tests\Purge;

use Austral\TrashBundle\Tests\Fixtures\Catalog\Article;
use Austral\TrashBundle\Tests\Fixtures\Catalog\Bookmark;
use Austral\TrashBundle\Tests\TrashTestCase;

/**
 * The objects deleted long enough ago are deleted permanently.
 */
final class TrashPurgerTest extends TrashTestCase
{
  public function testOnlyTheOldDeletions(): void
  {
    $this->trashOn('2026-10-01', 'old');
    $this->trashOn('2026-11-25', 'recent');
    $this->now('2026-12-01 10:00:00');

    self::assertSame(1, $this->purger()->count(30));
    $result = $this->purger()->purge(30);

    self::assertSame(1, $result->purged);
    self::assertSame([], $result->failures);
    self::assertSame(['Recent'], array_keys($this->items()));
    self::assertSame(1, $this->rows('article'));
  }

  public function testAGroupCountsOnce(): void
  {
    $this->now('2026-10-01');
    $child = new Article('child');
    $child->parent = $article = new Article('a');
    $this->save($article, $child);
    $this->trash->trash($article);
    $this->now('2026-12-01');

    self::assertSame(1, $this->purger()->count(30));
    self::assertSame(1, $this->purger()->purge(30)->purged);
    self::assertSame(0, $this->rows('article'));
  }

  /**
   * The first object cannot be deleted: the next ones are.
   */
  public function testAFailureDoesNotStopThePurge(): void
  {
    $this->trashOn('2026-10-01', 'blocked');
    $this->trashOn('2026-10-02', 'free');
    $this->doctrine->getConnection()->executeStatement("CREATE TRIGGER refuse BEFORE DELETE ON article WHEN OLD.id = 'blocked' BEGIN SELECT RAISE(ABORT, 'used elsewhere'); END");
    $this->now('2026-12-01');
    $blocked = $this->items()['Blocked']->getId();

    $result = $this->purger()->purge(30);

    self::assertSame(1, $result->purged);
    self::assertSame([$blocked], array_keys($result->failures));
    self::assertStringContainsString('Blocked', $result->failures[$blocked]);
    self::assertSame(['Blocked'], array_keys($this->items()));
    self::assertNull($this->read(Article::class, 'blocked'), 'Still hidden.');
    $this->assertFiltered();
  }

  /**
   * The first deleted is purged first: the bookmark before the article that it uses.
   */
  public function testTheOrderOfTheDeletions(): void
  {
    $this->now('2026-10-01');
    $bookmark = new Bookmark('mark');
    $bookmark->article = $article = new Article('a');
    $this->save($article, $bookmark);
    $this->trash->trash($bookmark);
    $this->now('2026-10-02');
    $this->trash->trash($article);
    $this->now('2026-12-01');

    self::assertSame([], $this->purger()->purge(30)->failures);
    self::assertSame([], $this->items());
  }

  public function testOneDayAtLeast(): void
  {
    $this->expectException(\InvalidArgumentException::class);
    $this->purger()->purge(0);
  }

  private function trashOn(string $date, string $id): void
  {
    $this->now($date);
    $this->save($article = new Article($id));
    $this->trash->trash($article);
  }
}
