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
use Austral\TrashBundle\Tests\Fixtures\Catalog\Document;
use Austral\TrashBundle\Tests\Fixtures\Catalog\Pin;

/**
 * The deletions of the modules of the admin go to the trash.
 */
final class DeletionTest extends AdminWebTestCase
{
  public function testTheDeletedObjectIsInTheTrashWithItsUser(): void
  {
    $child = new Article('child');
    $child->parent = $article = new Article('a');
    $this->save($article, $child, new Article('b'));
    $user = $this->login('root');

    self::assertSame(302, $this->post('/articles/a/delete'));

    $items = $this->items();
    self::assertSame(['A', 'Child'], array_keys($items));
    self::assertSame('articles', $items['A']->getModule());
    self::assertSame($user->getId(), $items['A']->getDeletedById());
    self::assertSame((string) $user, $items['A']->getDeletedByName());
    self::assertSame(3, $this->rows('article'));

    $this->page('/articles');
    $this->assertPageContains('The item is in the trash.');
    self::assertSelectorTextContains('main', 'B');
    $this->client->request('GET', self::ADMIN.'/articles/a/edit');
    self::assertResponseStatusCodeSame(404);
  }

  public function testTheJsonResponse(): void
  {
    $this->save(new Article('a'));
    $this->login('root');

    self::assertSame(['status' => 'trashed', 'id' => 'a'], $this->json('/articles/a/delete'));
  }

  public function testTheTextsOfTheConfirmation(): void
  {
    $this->save(new Article('a'), new Pin('p'), new Document('d'));
    $this->login('root');

    $this->page('/articles');
    $this->assertPageContains('Move to the trash?', 'restored for 30 days', 'Move all to the trash?', 'Move the selection to the trash?');
    $this->page('/articles/a/edit');
    $this->assertPageContains('Move to the trash?', 'restored for 30 days');
    $this->page('/pins');
    $this->assertPageNotContains('to the trash');
  }

  public function testTheTextsWithoutAutomaticPurge(): void
  {
    $this->start(['purge' => ['after_days' => 0]]);
    $this->save(new Article('a'));
    $this->login('root');

    $this->page('/articles');

    $this->assertPageContains('Move to the trash?', 'it can be restored.');
    $this->assertPageNotContains('0 days', '%days%');
  }

  public function testAnEntityWithoutTrashIsDeleted(): void
  {
    $this->save(new Pin('p'));
    $this->login('root');

    self::assertSame(['status' => 'deleted', 'id' => 'p'], $this->json('/pins/p/delete'));
    self::assertSame(0, $this->rows('pin'));
    self::assertSame([], $this->items());
  }

  /**
   * The name of the object is in the message: it is escaped.
   */
  public function testARefusedDeletion(): void
  {
    $pin = new Pin('p');
    $pin->article = $article = new Article('a', 'The <b>article</b>');
    $this->save($article, $pin);
    $this->login('root');

    self::assertSame(302, $this->post('/articles/a/delete'));
    $this->page('/articles');
    $this->assertPageContains('cannot be deleted, it is used by: Pin (1).');
    $this->assertPageNotContains('The <b>article</b>');

    $response = $this->json('/articles/a/delete', [], 409);
    self::assertSame('refused', $response['status']);
    self::assertSame('"The <b>article</b>" cannot be deleted, it is used by: Pin (1).', $response['message']);
    self::assertSame([], $this->items());
  }

  public function testTheBatchDeletion(): void
  {
    $pin = new Pin('p');
    $pin->article = $pinned = new Article('pinned');
    $this->save(new Article('a'), new Article('b'), $pinned, $pin);
    $this->login('root');

    $response = $this->json('/articles/batch', ['action' => 'delete', 'ids' => ['a', 'b', 'pinned']]);

    self::assertSame(2, $response['count']);
    self::assertSame(1, $response['skipped']);
    self::assertSame(['"Pinned" cannot be deleted, it is used by: Pin (1).'], $response['reasons']);
    self::assertSame(['A', 'B'], array_keys($this->items()));
    $this->page('/articles');
    $this->assertPageContains('2 items are in the trash.', 'it is used by: Pin (1).');
  }

  public function testTheWholeList(): void
  {
    $child = new Article('child');
    $child->parent = $article = new Article('a');
    $this->save($article, $child, new Article('b'));
    $this->login('root');

    self::assertSame('truncated', $this->json('/articles/delete-all')['status']);

    self::assertSame(['A', 'B', 'Child'], array_keys($this->items()));
    self::assertSame(3, $this->rows('article'));
    $this->page('/articles');
    $this->assertPageContains('The items are in the trash.');
  }

  public function testNothingWithoutPostNorToken(): void
  {
    $this->save(new Article('a'));
    $this->login('root');

    $this->client->request('GET', self::ADMIN.'/articles/a/delete');
    self::assertResponseStatusCodeSame(405);
    $this->client->request('POST', self::ADMIN.'/articles/a/delete');
    self::assertResponseStatusCodeSame(403);
    self::assertSame([], $this->items());
  }

  /**
   * Disabled: the deletions are real again, the objects already in the trash stay hidden.
   */
  public function testTheTrashDisabled(): void
  {
    $this->start(['enabled' => false]);
    $this->save(new Article('a'), new Article('b'));
    $this->trashObject(Article::class, 'b', 'articles');
    $this->login('root');

    $this->page('/articles');
    $this->assertPageNotContains('to the trash');
    self::assertSame(['status' => 'deleted', 'id' => 'a'], $this->json('/articles/a/delete'));

    self::assertSame(['B'], array_keys($this->items()));
    self::assertSame(1, $this->rows('article'));
    $this->client->request('GET', self::ADMIN.'/articles/b/edit');
    self::assertResponseStatusCodeSame(404);
    self::assertSame(302, $this->post('/trash/'.$this->items()['B']->getId().'/restore'), 'They can still be restored.');
    self::assertSame([], $this->items());
  }

  public function testTheExcludedModules(): void
  {
    $this->start(['modules' => ['exclude' => ['articles']]]);

    $this->assertModules(articles: 'deleted', documents: 'trashed');
  }

  public function testTheIncludedModules(): void
  {
    $this->start(['modules' => ['include' => ['articles', 'pins']]]);

    $this->assertModules(articles: 'trashed', documents: 'deleted');
    $this->save(new Pin('p'));
    self::assertSame('deleted', $this->json('/pins/p/delete')['status'], 'The entity must have a trash too.');
  }

  /**
   * A real deletion does not see the objects of the trash: without a refusal, the database gives an error, or takes them.
   */
  public function testARealDeletionNeededByTheTrash(): void
  {
    $this->start(['modules' => ['exclude' => ['articles']]]);
    $child = new Article('child');
    $child->parent = $article = new Article('a');
    $this->save($article, $child, new Article('free'));
    $this->trashObject(Article::class, 'child', 'articles');
    $this->login('root');

    $response = $this->json('/articles/a/delete', [], 409);

    self::assertSame('refused', $response['status']);
    self::assertSame('"A" cannot be deleted, it is used by items of the trash: Article (1). Restore them or delete them permanently first.', $response['message']);
    self::assertSame(3, $this->rows('article'));
    self::assertSame(['Child'], array_keys($this->items()));
    self::assertSame('deleted', $this->json('/articles/free/delete')['status']);

    self::assertSame(302, $this->post('/trash/'.$this->items()['Child']->getId().'/delete'));
    self::assertSame('deleted', $this->json('/articles/a/delete')['status'], 'Once the trash does not need it any more.');
  }

  private function assertModules(string $articles, string $documents): void
  {
    $this->save(new Article('a'), new Document('d'));
    $this->login('root');
    self::assertSame($articles, $this->json('/articles/a/delete')['status']);
    self::assertSame($documents, $this->json('/documents/d/delete')['status']);
  }
}
