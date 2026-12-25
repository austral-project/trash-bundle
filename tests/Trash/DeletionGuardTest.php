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
use Austral\TrashBundle\Tests\Fixtures\Catalog\Pin;
use Austral\TrashBundle\Tests\TrashTestCase;
use Austral\TrashBundle\Trash\DeletionGuard;

/**
 * The real deletion of an object that objects of the trash reference.
 */
final class DeletionGuardTest extends TrashTestCase
{
  public function testAnObjectOfTheTrashNeedsTheObject(): void
  {
    $article = new Article('a');
    $comment = new Comment('c');
    $comment->article = $article;
    $bookmark = new Bookmark('b');
    $bookmark->article = $article;
    $this->save($article, $comment, $bookmark);
    $this->trash->trash($comment);
    $this->trash->trash($bookmark);

    $exception = $this->refused(fn () => $this->guard()->prepare($article));

    self::assertSame('trash.refused.trashed', $exception->getReason());
    self::assertStringContainsString('Comment (1)', (string) $exception->getParameters()['%references%']);
    self::assertStringContainsString('Bookmark (1)', (string) $exception->getParameters()['%references%']);
    $this->assertFiltered();
  }

  public function testTheLiveReferencesAreNotForTheTrash(): void
  {
    $article = new Article('a');
    $comment = new Comment('c');
    $comment->article = $article;
    $this->save($article, $comment);
    $article = $this->read(Article::class, 'a');
    self::assertNotNull($article);

    $this->guard()->prepare($article);
    $this->doctrine->remove($article);
    $this->doctrine->flush();

    self::assertSame(0, $this->rows('article'));
    self::assertSame(0, $this->rows('comment'));
  }

  /**
   * The object of the trash references an entity deleted in cascade, at the second level.
   */
  public function testTheEntitiesDeletedInCascade(): void
  {
    $child = new Article('child');
    $child->parent = $article = new Article('a');
    $grandChild = new Article('grand-child');
    $grandChild->parent = $child;
    $comment = new Comment('c');
    $comment->article = $grandChild;
    $this->save($article, $child, $grandChild, $comment);
    $this->trash->trash($comment);

    $exception = $this->refused(fn () => $this->guard()->prepare($article));

    self::assertSame('Comment (1)', $exception->getParameters()['%references%']);
  }

  public function testTheNullableReferencesAreSetToNull(): void
  {
    $category = new Category('category');
    $trashed = new Article('a');
    $live = new Article('b');
    $trashed->category = $live->category = $category;
    $this->save($category, $trashed, $live);
    $item = $this->trash->trash($trashed);

    $this->guard()->prepare($category);
    self::assertNull($trashed->category);
    self::assertSame($category, $live->category, 'The live entities are for the database.');
    $this->doctrine->remove($category);
    $this->doctrine->flush();

    self::assertSame(0, $this->rows('category'));
    $this->doctrine->clear();
    $restored = $this->trash->restore($item);
    self::assertInstanceOf(Article::class, $restored);
    self::assertNull($restored->category);
  }

  /**
   * The entities that the database deletes are not loaded: they would break the next flush.
   */
  public function testTheCascadesAreNotLoaded(): void
  {
    $child = new Article('child');
    $child->parent = $article = new Article('a');
    $this->save($article, $child);
    $article = $this->read(Article::class, 'a');
    self::assertNotNull($article);

    $this->guard()->prepare($article);
    $this->doctrine->remove($article);
    $this->doctrine->flush();
    $this->save(new Pin('p'));

    self::assertSame(0, $this->rows('article'));
    self::assertSame(1, $this->rows('pin'));
  }

  /**
   * A refusal changes nothing: the nullable references neither.
   */
  public function testARefusalChangesNothing(): void
  {
    $article = new Article('a');
    $comment = new Comment('c');
    $comment->article = $article;
    $category = new Category('category');
    $article->category = $category;
    $this->save($category, $article, $comment);
    $this->trash->trash($comment);

    $this->refused(fn () => $this->guard()->prepare($article));
    $this->doctrine->flush();

    self::assertSame(1, $this->rows('article'));
    self::assertSame(1, $this->rows('comment'));
    self::assertSame(['C'], array_keys($this->items()));
  }

  /**
   * No entity with a trash references a pin: the metadata are enough, without any query (the table of the trash is not
   * there any more).
   */
  public function testNoQueryForTheOtherClasses(): void
  {
    $pin = new Pin('p');
    $this->save($pin);
    $this->doctrine->getConnection()->executeStatement('DROP TABLE austral_trash_item');

    $this->guard()->prepare($pin);
    $this->guard()->prepare(new \stdClass());

    self::assertSame(1, $this->rows('pin'));
  }

  private function guard(): DeletionGuard
  {
    $guard = $this->kernel->getContainer()->get('austral.trash.deletion_guard');
    self::assertInstanceOf(DeletionGuard::class, $guard);

    return $guard;
  }
}
