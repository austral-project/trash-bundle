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

/**
 * The trash of a user: the objects that he could delete, and nothing else.
 */
final class TrashRightsTest extends AdminWebTestCase
{
  private const array TRASH = ['ROLE_TRASH', 'ROLE_TRASH_RESTORE', 'ROLE_TRASH_DELETE', 'ROLE_TRASH_TRUNCATE'];

  public function testNoTrashWithoutItsRole(): void
  {
    $this->content();
    $this->editor(['ROLE_ARTICLES', 'ROLE_ARTICLES_DELETE']);
    $this->login('editor');

    $this->client->request('GET', self::ADMIN.'/trash');

    self::assertResponseStatusCodeSame(403);
  }

  public function testTheActionsNeedTheirRoles(): void
  {
    $this->content();
    $this->editor(['ROLE_TRASH', 'ROLE_ARTICLES', 'ROLE_ARTICLES_DELETE']);
    $this->login('editor');
    $id = $this->items()['Article']->getId();

    $this->page('/trash');
    $this->assertPageContains('Article');
    $this->assertPageNotContains("/trash/{$id}/restore", "/trash/{$id}/delete", 'Empty the trash');
    foreach (["/trash/{$id}/restore", "/trash/{$id}/delete", '/trash/delete-all'] as $url)
    {
      self::assertSame(403, $this->post($url), $url);
    }
    foreach (['restore', 'delete'] as $action)
    {
      self::assertContains($this->post('/trash/batch', ['action' => $action, 'ids' => [$id]]), [400, 403], $action);
    }
    self::assertCount(5, $this->items());
  }

  /**
   * The list of a module without the right to delete: nothing of this module in the trash.
   */
  public function testAModuleWithoutTheRightToDelete(): void
  {
    $this->content();
    $this->editor([...self::TRASH, 'ROLE_ARTICLES', 'ROLE_DOCUMENTS', 'ROLE_DOCUMENTS_DELETE']);
    $this->login('editor');

    $this->assertHidden('Article');
  }

  /**
   * A module removed from the admin since the deletion: only root sees its objects.
   */
  public function testAModuleRemovedFromTheAdmin(): void
  {
    $this->content();
    $this->editor([...self::TRASH, 'ROLE_ARTICLES', 'ROLE_ARTICLES_DELETE']);
    $this->login('editor');
    $this->assertHidden('Removed');

    $this->login('root');
    $this->page('/trash');
    $id = $this->items()['Removed']->getId();
    $this->assertPageContains($id);
    self::assertSame(302, $this->post("/trash/{$id}/restore"));
    self::assertArrayNotHasKey('Removed', $this->items());
  }

  public function testTheRightsByObject(): void
  {
    $this->content();
    $this->editor([...self::TRASH, 'ROLE_DOCUMENTS', 'ROLE_DOCUMENTS_DELETE']);
    $this->login('editor');
    $items = $this->items();

    $this->page('/trash');
    $this->assertPageContains($items['Mine']->getId(), $items['Locked']->getId());
    $this->assertHidden('Other');

    // Visible, but the rule refuses its deletion
    $locked = $items['Locked']->getId();
    self::assertSame(403, $this->post("/trash/{$locked}/restore"));
    self::assertContains($this->post("/trash/{$locked}/delete"), [302, 403]);
    self::assertSame(0, $this->json('/trash/batch', ['action' => 'restore', 'ids' => [$locked]])['count']);
    self::assertSame(0, $this->json('/trash/batch', ['action' => 'delete', 'ids' => [$locked]])['count']);
    self::assertCount(5, $this->items());

    self::assertSame(302, $this->post('/trash/'.$items['Mine']->getId().'/restore'));
    self::assertArrayNotHasKey('Mine', $this->items());
  }

  public function testTheEmptyingIsLimitedToTheUser(): void
  {
    $this->content();
    $this->editor([...self::TRASH, 'ROLE_DOCUMENTS', 'ROLE_DOCUMENTS_DELETE']);
    $this->login('editor');

    $response = $this->json('/trash/delete-all');

    self::assertSame(1, $response['count']);
    self::assertSame(1, $response['refused'], 'The locked document; the others do not exist for this user.');

    self::assertSame(['Article', 'Locked', 'Other', 'Removed'], array_keys($this->items()));
    self::assertSame(2, $this->rows('document'));
  }

  public function testAUserWithAllTheObjects(): void
  {
    $this->content();
    $this->editor([...self::TRASH, 'ROLE_DOCUMENTS', 'ROLE_DOCUMENTS_DELETE', 'ROLE_DOCUMENTS_ALL_OBJECTS']);
    $this->login('editor');
    $items = $this->items();

    self::assertSame(302, $this->post('/trash/'.$items['Other']->getId().'/restore'));
    self::assertSame(302, $this->post('/trash/'.$items['Locked']->getId().'/restore'));
    self::assertSame(['Article', 'Mine', 'Removed'], array_keys($this->items()));
  }

  /**
   * Not in the list, and none of its actions, one by one or in batch.
   */
  private function assertHidden(string $label): void
  {
    $id = $this->items()[$label]->getId();
    $this->page('/trash');
    $this->assertPageNotContains($id);
    foreach (['restore', 'delete'] as $action)
    {
      self::assertSame(404, $this->post("/trash/{$id}/{$action}"), $action);
      self::assertSame(0, $this->json('/trash/batch', ['action' => $action, 'ids' => [$id]])['count']);
    }
    self::assertArrayHasKey($label, $this->items());
  }

  private function content(): void
  {
    $this->save(new Article('article'), new Article('removed'), new Document('mine', 'editor'), new Document('locked', 'editor', false), new Document('other', 'someone'));
    foreach ([[Article::class, 'article', 'articles'], [Article::class, 'removed', 'old/articles'], [Document::class, 'mine', 'documents'], [Document::class, 'locked', 'documents'], [Document::class, 'other', 'documents']] as [$class, $id, $module])
    {
      $this->trashObject($class, $id, $module);
    }
  }
}
