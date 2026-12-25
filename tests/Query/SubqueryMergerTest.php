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

namespace Austral\TrashBundle\Tests\Query;

use Austral\TrashBundle\Query\SubqueryMerger;
use Austral\TrashBundle\Query\TrashIdFunction;
use Austral\TrashBundle\Query\TrashInFunction;
use Austral\TrashBundle\Tests\Fixtures\Catalog\Article;
use Austral\TrashBundle\Tests\Fixtures\Catalog\Category;
use Austral\TrashBundle\Tests\Fixtures\Catalog\Comment;
use Austral\TrashBundle\Tests\Fixtures\Catalog\Numbered;
use Austral\TrashBundle\Tests\Fixtures\Entity\TrashItem;
use Austral\TrashBundle\Tests\TrashTestCase;
use Doctrine\ORM\QueryBuilder;

/**
 * The query of a module inside the query of the trash: the aliases and the parameters of the two do not mix.
 */
final class SubqueryMergerTest extends TrashTestCase
{
  /**
   * The same alias "root", the same parameter "name", an alias in a text and a subquery with the same alias.
   */
  public function testTheAliasesAndTheParameters(): void
  {
    $this->articles();
    $subquery = $this->doctrine->createQueryBuilder()
      ->select('root.id')
      ->from(Article::class, 'root')
      ->join('root.category', 'category')
      ->where('category.name = :name')
      ->andWhere("root.name <> 'root.name :name'")
      ->andWhere('EXISTS (SELECT note.id FROM '.Comment::class.' note WHERE note.article = root)')
      ->setParameter('name', 'News');
    $query = $this->doctrine->createQueryBuilder()
      ->select('root.id')
      ->from(Article::class, 'root')
      ->where('root.name LIKE :name')
      ->setParameter('name', '%')
      ->orderBy('root.id');

    $query->andWhere('root.id IN ('.new SubqueryMerger()->merge($query, $subquery, 'inner').')');

    self::assertSame(['a'], $query->getQuery()->getSingleColumnResult());
    self::assertSame('%', $query->getParameter('name')?->getValue(), 'The outer parameter is kept.');
    self::assertSame('News', $query->getParameter('inner_name')?->getValue());
    self::assertStringContainsString("'root.name :name'", (string) $query->getDQL(), 'A text is not changed.');
  }

  /**
   * A parameter set but not used any more: Doctrine would refuse it.
   */
  public function testAnUnusedParameter(): void
  {
    $this->articles();
    $subquery = $this->doctrine->createQueryBuilder()->select('root.id')->from(Article::class, 'root')->setParameter('unused', 1);
    $query = $this->doctrine->createQueryBuilder()->select('root.id')->from(Article::class, 'root');

    $query->where('root.id IN ('.new SubqueryMerger()->merge($query, $subquery, 'inner').')');

    self::assertCount(0, $query->getParameters());
    self::assertCount(3, $query->getQuery()->getResult());
  }

  /**
   * The items by the ids of their objects: read in the trash, and compared as text.
   */
  public function testTheItemsOfTheObjects(): void
  {
    $this->save(new Numbered(), $second = new Numbered());
    $this->trash->trash($second);
    $this->doctrine->clear();

    $subquery = $this->doctrine->createQueryBuilder()->select(TrashIdFunction::NAME.'(root.id)')->from(Numbered::class, 'root')->where('root.id > :id');
    self::assertSame(["Numbered {$second->id}"], $this->labels($subquery->setParameter('id', 1)));
    self::assertSame([], $this->labels($subquery->setParameter('id', 2)));
    $this->assertFiltered();
  }

  /**
   * The labels of the items whose object is in the subquery.
   *
   * @return list<string>
   */
  private function labels(QueryBuilder $subquery): array
  {
    $query = $this->doctrine->createQueryBuilder()->select('root.label')->from(TrashItem::class, 'root');
    $query->where(\sprintf('%s(root.objectId, %s) = 1', TrashInFunction::NAME, new SubqueryMerger()->merge($query, $subquery, 'inner')));

    return $query->getQuery()->getSingleColumnResult();
  }

  /**
   * a (category News, a comment), b (category News), c.
   */
  private function articles(): void
  {
    $category = new Category('c', 'News');
    $first = new Article('a');
    $second = new Article('b');
    $first->category = $second->category = $category;
    $comment = new Comment('comment');
    $comment->article = $first;
    $this->save($category, $first, $second, new Article('c'), $comment);
  }
}
