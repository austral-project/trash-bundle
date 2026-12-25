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

namespace Austral\TrashBundle\Tests\Bridge\Admin;

use Austral\TrashBundle\Tests\Fixtures\Catalog\Article;
use Austral\TrashBundle\Tests\Fixtures\Catalog\Bookmark;
use Austral\TrashBundle\Tests\Fixtures\Catalog\Document;

/**
 * The page of the trash: what it shows, restore, delete permanently, empty.
 */
final class TrashModuleTest extends AdminWebTestCase
{
  public function testTheList(): void
  {
    $child = new Article('child', 'The child');
    $child->parent = $article = new Article('a', 'An <i>article</i>');
    $this->save($article, $child);
    $user = $this->login('root');
    $this->post('/articles/a/delete');

    $this->page('/trash');

    $this->assertPageContains('An &lt;i&gt;article&lt;/i&gt;', (string) $user, 'Delete permanently', 'Restore?', 'Empty the trash', 'this action cannot be undone');
    $this->assertPageNotContains('An <i>article</i>', 'The child', 'Move to the trash?');
    self::assertSame(0, preg_match('/trash\.(?:actions|fields|confirm)\.\w+/', $this->html(), $matches), 'Not translated: '.($matches[0] ?? ''));
  }

  public function testTheEmptyTrash(): void
  {
    $this->login('root');

    $this->page('/trash');

    self::assertSelectorNotExists('[data-confirm="Restore?"]');
  }

  public function testTheFilters(): void
  {
    $this->save(new Article('a', 'First'), new Article('b', 'Second'), new Document('d', 'root'));
    foreach ([[Article::class, 'a', 'articles'], [Article::class, 'b', 'articles'], [Document::class, 'd', 'documents']] as [$class, $id, $module])
    {
      $this->trashObject($class, $id, $module);
    }
    $this->login('root');
    $items = $this->items();

    $this->page('/trash?'.http_build_query(['filters' => ['default' => ['module' => 'articles']]]));
    $this->assertPageContains($items['First']->getId(), $items['Second']->getId());
    $this->assertPageNotContains($items['D']->getId());
    $this->page('/trash?'.http_build_query(['filters' => ['default' => ['module' => '', 'search' => 'Seco']]]));
    $this->assertPageContains($items['Second']->getId());
    $this->assertPageNotContains($items['First']->getId(), $items['D']->getId());
  }

  public function testTheRestoration(): void
  {
    $child = new Article('child');
    $child->parent = $article = new Article('a');
    $this->save($article, $child);
    $this->trashObject(Article::class, 'a', 'articles');
    $this->login('root');

    self::assertSame(302, $this->post('/trash/'.$this->items()['A']->getId().'/restore'));

    self::assertSame([], $this->items());
    $this->page('/trash');
    $this->assertPageContains('The item is restored.');
    $this->page('/articles/child/edit');
  }

  public function testARefusedRestoration(): void
  {
    $bookmark = new Bookmark('mark');
    $bookmark->article = $article = new Article('a');
    $this->save($article, $bookmark);
    $this->trashObject(Bookmark::class, 'mark', 'articles');
    $this->trashObject(Article::class, 'a', 'articles');
    $this->login('root');

    $response = $this->json('/trash/'.$this->items()['Mark']->getId().'/restore', [], 409);

    self::assertSame('refused', $response['status']);
    self::assertSame('"Mark" cannot be restored: restore "A" first, it is in the trash.', $response['message']);
    self::assertCount(2, $this->items());
  }

  public function testNothingWithoutPostNorToken(): void
  {
    $this->save(new Article('a'));
    $this->trashObject(Article::class, 'a', 'articles');
    $this->login('root');
    $id = $this->items()['A']->getId();

    foreach (["/trash/{$id}/restore", "/trash/{$id}/delete", '/trash/delete-all', '/trash/batch'] as $url)
    {
      $this->client->request('GET', self::ADMIN.$url);
      self::assertContains($this->client->getResponse()->getStatusCode(), [404, 405], "GET {$url}");
      $this->client->request('POST', self::ADMIN.$url, ['action' => 'delete', 'ids' => [$id]]);
      self::assertSame(403, $this->client->getResponse()->getStatusCode(), "POST {$url} without token");
    }
    self::assertCount(1, $this->items());
    self::assertSame(1, $this->rows('article'));
  }

  public function testThePermanentDeletion(): void
  {
    $this->save(new Article('a'), new Article('b'));
    $this->trashObject(Article::class, 'a', 'articles');
    $this->login('root');

    self::assertSame(302, $this->post('/trash/'.$this->items()['A']->getId().'/delete'));

    self::assertSame([], $this->items(), 'The item itself does not go to the trash.');
    self::assertSame(1, $this->rows('article'));
    $this->page('/trash');
    $this->assertPageContains('The item is permanently deleted.');
  }

  public function testAPermanentDeletionRefusedByTheDatabase(): void
  {
    $this->save(new Article('a'));
    $this->trashObject(Article::class, 'a', 'articles');
    $this->doctrine()->getConnection()->executeStatement("CREATE TRIGGER refuse BEFORE DELETE ON article BEGIN SELECT RAISE(ABORT, 'used elsewhere'); END");
    $this->login('root');

    $response = $this->json('/trash/'.$this->items()['A']->getId().'/delete', [], 409);

    self::assertStringContainsString('"A" cannot be deleted permanently', $response['message']);
    self::assertStringNotContainsString('used elsewhere', $response['message'], 'The error of the database is not shown.');
    self::assertCount(1, $this->items());
    self::assertSame(1, $this->rows('article'));
  }

  public function testTheBatchActions(): void
  {
    $this->save(new Article('a'), new Article('b'), new Article('c'), new Article('d'));
    foreach (['a', 'b', 'c', 'd'] as $id)
    {
      $this->trashObject(Article::class, $id, 'articles');
    }
    $this->login('root');
    $this->page('/trash');
    $this->assertPageContains('Restore the selection?', 'The selected items are deleted');
    $items = $this->items();

    self::assertSame(2, $this->json('/trash/batch', ['action' => 'restore', 'ids' => [$items['A']->getId(), $items['B']->getId()]])['count']);
    self::assertSame(['C', 'D'], array_keys($this->items()));
    self::assertSame(1, $this->json('/trash/batch', ['action' => 'delete', 'ids' => [$items['C']->getId()]])['count']);

    self::assertSame(['D'], array_keys($this->items()));
    self::assertSame(3, $this->rows('article'));
  }

  public function testTheEmptyingOfTheTrash(): void
  {
    $child = new Article('child');
    $child->parent = $article = new Article('a');
    $this->save($article, $child, new Article('b'), new Article('kept'));
    $this->trashObject(Article::class, 'child', 'articles');
    $this->trashObject(Article::class, 'a', 'articles');
    $this->trashObject(Article::class, 'b', 'articles');
    $this->login('root');

    $response = $this->json('/trash/delete-all');

    self::assertSame('truncated', $response['status']);
    self::assertArrayNotHasKey('refused', $response);
    self::assertSame([], $this->items());
    self::assertSame(1, $this->rows('article'));
    $this->page('/trash');
    $this->assertPageContains('The trash is empty.');
  }

  /**
   * One object refused by the database, before the others.
   */
  public function testTheEmptyingGoesOnAfterARefusal(): void
  {
    $this->save(new Article('a'), new Article('b'), new Article('c'));
    foreach (['a', 'b', 'c'] as $id)
    {
      $this->trashObject(Article::class, $id, 'articles');
    }
    $this->doctrine()->getConnection()->executeStatement("CREATE TRIGGER refuse BEFORE DELETE ON article WHEN OLD.id = 'a' BEGIN SELECT RAISE(ABORT, 'used elsewhere'); END");
    $this->login('root');

    self::assertSame(1, $this->json('/trash/delete-all')['refused']);

    self::assertSame(['A'], array_keys($this->items()));
    self::assertSame(1, $this->rows('article'));
  }

  /**
   * An article and the bookmark that uses it, both in the trash: emptied in one time.
   */
  public function testTheEmptyingWithLinkedObjects(): void
  {
    $bookmark = new Bookmark('mark');
    $bookmark->article = $article = new Article('a');
    $this->save($article, $bookmark);
    $this->trashObject(Bookmark::class, 'mark', 'articles');
    $this->trashObject(Article::class, 'a', 'articles');
    $this->login('root');

    $this->json('/trash/delete-all');

    self::assertSame([], $this->items());
  }
}
