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

use Austral\TrashBundle\Tests\Fixtures\Catalog\Article;
use Austral\TrashBundle\Tests\Fixtures\Catalog\Bookmark;
use Austral\TrashBundle\Tests\Fixtures\Catalog\Category;
use Austral\TrashBundle\Tests\Fixtures\Catalog\Comment;
use Austral\TrashBundle\Tests\Fixtures\Catalog\Note;
use Austral\TrashBundle\Tests\Fixtures\Catalog\Pin;
use Austral\TrashBundle\Tests\TrashTestCase;

/**
 * The objects linked to an object of the trash: as the deletion would treat them (cascade, SET NULL, refusal).
 */
final class ReferencesTest extends TrashTestCase
{
  public function testTheDependentsGoWithTheirParent(): void
  {
    $this->tree();
    $article = $this->read(Article::class, 'a');
    self::assertNotNull($article);

    $root = $this->trash->trash($article, 'articles');

    $items = $this->items();
    self::assertSame(['A', 'Child', 'Comment', 'Grandchild'], array_keys($items));
    foreach (['Child', 'Comment', 'Grandchild'] as $label)
    {
      self::assertSame($root->getId(), $items[$label]->getParentItem()?->getId(), "{$label} belongs to the group.");
      self::assertNull($items[$label]->getModule());
      self::assertEquals($root->getDeletedAt(), $items[$label]->getDeletedAt());
    }
    self::assertNull($this->read(Article::class, 'grandchild'));
    self::assertNull($this->read(Comment::class, 'comment'));
    self::assertNotNull($this->read(Note::class, 'note'), 'A note has no trash: nothing changes for it.');
  }

  public function testTheGroupIsRestoredTogether(): void
  {
    $this->tree();
    $article = $this->read(Article::class, 'a');
    self::assertNotNull($article);
    $root = $this->trash->trash($article);
    $this->doctrine->clear();

    $this->trash->restore($root);

    self::assertSame([], $this->items());
    self::assertCount(3, $this->doctrine->getRepository(Article::class)->findAll());
    self::assertNotNull($this->read(Comment::class, 'comment'));
  }

  public function testTheGroupIsPurgedTogether(): void
  {
    $this->tree();
    $article = $this->read(Article::class, 'a');
    self::assertNotNull($article);

    $this->trash->purge($this->trash->trash($article));

    self::assertSame([], $this->items());
    foreach (['article', 'comment', 'note'] as $table)
    {
      self::assertSame(0, $this->rows($table), $table);
    }
  }

  /**
   * A comment deleted before its article: it is not in the group of the article, but the article cannot be deleted
   * permanently without it.
   */
  public function testAnObjectAlreadyInTheTrash(): void
  {
    $this->tree();
    $comment = $this->read(Comment::class, 'comment');
    self::assertNotNull($comment);
    $this->trash->trash($comment);
    $article = $this->read(Article::class, 'a');
    self::assertNotNull($article);

    $root = $this->trash->trash($article);
    self::assertNull($this->items()['Comment']->getParentItem());
    $this->trash->restore($root);
    self::assertSame(['Comment'], array_keys($this->items()), 'Deleted alone, restored alone.');

    $article = $this->read(Article::class, 'a');
    self::assertNotNull($article);
    $this->trash->purge($this->trash->trash($article));
    self::assertSame([], $this->items());
    self::assertSame(0, $this->rows('comment'));
  }

  public function testAChildWaitsForItsParent(): void
  {
    $this->tree();
    $article = $this->read(Article::class, 'a');
    self::assertNotNull($article);
    $this->trash->trash($article);

    $exception = $this->refused(fn () => $this->trash->restore($this->items()['Child']));

    self::assertSame('trash.refused.parent', $exception->getReason());
    self::assertSame(['%label%' => 'Child', '%parent%' => 'A'], $exception->getParameters());
    self::assertCount(4, $this->items());
  }

  public function testTheNullableLinksAreGivenBack(): void
  {
    $first = new Article('a');
    $second = new Article('b');
    $first->category = $second->category = $category = new Category('c');
    $this->save($category, $first, $second);

    $item = $this->trash->trash($category);
    self::assertCount(2, $item->getReferences());
    self::assertNull($this->read(Article::class, 'a')?->category);

    // Changed in the meantime: the new category stays
    $other = new Category('other');
    $second = $this->doctrine->find(Article::class, 'b');
    self::assertNotNull($second);
    $second->category = $other;
    $this->save($other);
    $this->trash->restore($this->items()['C']);

    self::assertSame('c', $this->read(Article::class, 'a')?->category?->getId());
    self::assertSame('other', $this->read(Article::class, 'b')?->category?->getId());
  }

  /**
   * The category and its article in the trash, restored in both orders.
   */
  public function testTheNullableLinkOfAnObjectInTheTrash(): void
  {
    $article = new Article('a');
    $article->category = $category = new Category('c');
    $this->save($category, $article);
    $this->trash->trash($article);
    $this->trash->trash($category);
    self::assertCount(1, $this->items()['C']->getReferences(), 'The article of the trash is linked too.');

    $this->trash->restore($this->items()['C']);
    $this->trash->restore($this->items()['A']);

    self::assertSame('c', $this->read(Article::class, 'a')?->category?->getId());
  }

  public function testAReferenceThatPreventsTheDeletion(): void
  {
    $pin = new Pin('p');
    $second = new Pin('q');
    $pin->article = $second->article = $article = new Article('a');
    $this->save($article, $pin, $second);

    $exception = $this->refused(fn () => $this->trash->trash($article));

    self::assertSame('trash.refused.referenced', $exception->getReason());
    self::assertSame(['%label%' => 'A', '%references%' => 'Pin (2)'], $exception->getParameters());
    self::assertSame([], $this->items());
    self::assertNotNull($this->read(Article::class, 'a'));
  }

  /**
   * The child of an article is pinned: the article cannot go without it.
   */
  public function testAReferenceToADependent(): void
  {
    $child = new Article('child');
    $child->parent = $article = new Article('a');
    $pin = new Pin('p');
    $pin->article = $child;
    $this->save($article, $child, $pin);

    self::assertSame('Child', $this->refused(fn () => $this->trash->trash($article))->getParameters()['%label%']);
    self::assertSame([], $this->items());
  }

  /**
   * The bookmark is in the trash: it does not prevent anything, but the article is not deleted permanently before it.
   */
  public function testAReferenceInTheTrash(): void
  {
    $bookmark = new Bookmark('mark');
    $bookmark->article = $article = new Article('a');
    $this->save($article, $bookmark);
    self::assertSame('trash.refused.referenced', $this->refused(fn () => $this->trash->trash($article))->getReason());

    $this->trash->trash($bookmark);
    $this->trash->trash($article);

    self::assertSame('trash.refused.parent', $this->refused(fn () => $this->trash->restore($this->items()['Mark']))->getReason());
    self::assertSame('trash.refused.referenced', $this->refused(fn () => $this->trash->purge($this->items()['A']))->getReason());
    $this->assertFiltered();
    $this->trash->purge($this->items()['Mark']);
    $this->trash->purge($this->items()['A']);
    self::assertSame([], $this->items());
  }

  /**
   * a > child > grandchild, a comment on the child, a note on a.
   */
  private function tree(): void
  {
    $article = new Article('a');
    $child = new Article('child');
    $child->parent = $article;
    $grandchild = new Article('grandchild');
    $grandchild->parent = $child;
    $comment = new Comment('comment');
    $comment->article = $child;
    $note = new Note('note');
    $note->article = $article;
    $this->save($article, $child, $grandchild, $comment, $note);
  }
}
