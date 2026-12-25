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

namespace Austral\TrashBundle\Tests\Filter;

use Austral\TrashBundle\Filter\FilterScope;
use Austral\TrashBundle\Tests\Fixtures\Catalog\Animal;
use Austral\TrashBundle\Tests\Fixtures\Catalog\Article;
use Austral\TrashBundle\Tests\Fixtures\Catalog\Car;
use Austral\TrashBundle\Tests\Fixtures\Catalog\Category;
use Austral\TrashBundle\Tests\Fixtures\Catalog\Dog;
use Austral\TrashBundle\Tests\Fixtures\Catalog\Numbered;
use Austral\TrashBundle\Tests\Fixtures\Catalog\Pin;
use Austral\TrashBundle\Tests\Fixtures\Catalog\Tag;
use Austral\TrashBundle\Tests\Fixtures\Catalog\Vehicle;
use Austral\TrashBundle\Tests\Fixtures\CoreKernel;
use Austral\TrashBundle\Tests\TrashTestCase;
use Doctrine\ORM\Tools\SchemaValidator;

/**
 * The objects in the trash are hidden from every read of Doctrine.
 */
final class TrashFilterTest extends TrashTestCase
{
  public function testTheMappingIsValid(): void
  {
    self::assertSame([], new SchemaValidator($this->doctrine)->validateMapping());
  }

  public function testTheReadsById(): void
  {
    $this->save($article = new Article('a'), new Article('b'));
    $this->trash->trash($article);

    self::assertNull($this->read(Article::class, 'a'));
    self::assertNotNull($this->read(Article::class, 'b'));
    self::assertSame(2, $this->rows('article'), 'Nothing is deleted.');
  }

  public function testTheQueriesAndTheRepositories(): void
  {
    $this->save($article = new Article('a'), new Article('b'));
    $this->trash->trash($article);
    $this->doctrine->clear();

    self::assertCount(1, $this->doctrine->getRepository(Article::class)->findAll());
    self::assertSame(1, $this->doctrine->getRepository(Article::class)->count([]));
    self::assertSame(['b'], $this->doctrine->createQuery('SELECT article.id FROM '.Article::class.' article')->getSingleColumnResult());
  }

  public function testTheCollections(): void
  {
    $category = new Category('c');
    $first = new Article('a');
    $second = new Article('b');
    $first->category = $second->category = $category;
    $this->save($category, $first, $second);
    $this->trash->trash($first);

    $category = $this->read(Category::class, 'c');
    self::assertNotNull($category);
    self::assertSame(['b'], array_map(static fn (Article $article): string => $article->getId(), $category->articles->getValues()));
  }

  public function testTheJoins(): void
  {
    $category = new Category('c');
    $first = new Article('a');
    $second = new Article('b');
    $first->category = $second->category = $category;
    $this->save($category, $first, $second);
    $this->trash->trash($first);
    $this->doctrine->clear();

    $names = $this->doctrine->createQuery('SELECT article.id FROM '.Category::class.' category LEFT JOIN category.articles article')->getSingleColumnResult();
    self::assertSame(['b'], $names);
  }

  public function testTheManyToMany(): void
  {
    $article = new Article('a');
    $article->tags->add($first = new Tag('t1'));
    $article->tags->add($second = new Tag('t2'));
    $this->save($article, $first, $second);
    $this->trash->trash($first);

    $article = $this->read(Article::class, 'a');
    self::assertNotNull($article);
    self::assertSame(['t2'], array_map(static fn (Tag $tag): string => $tag->getId(), $article->tags->getValues()));

    $this->trash->restore($this->items()['T1']);
    $article = $this->read(Article::class, 'a');
    self::assertNotNull($article);
    self::assertCount(2, $article->tags, 'The link was kept.');
  }

  public function testTheIntegerIds(): void
  {
    $this->save($first = new Numbered(), $second = new Numbered());
    $this->trash->trash($first);
    self::assertNotNull($first->id);
    self::assertNotNull($second->id);

    self::assertNull($this->read(Numbered::class, $first->id));
    self::assertNotNull($this->read(Numbered::class, $second->id));
    self::assertSame(["Numbered {$first->id}"], array_keys($this->items()), 'Without text, the class and the id.');
  }

  /**
   * The item keeps the root class: the object is hidden when it is read by its parent class too.
   */
  public function testTheInheritanceInOneTable(): void
  {
    $this->save(new Animal('cat'), $dog = new Dog('dog'));
    $this->trash->trash($dog);

    self::assertSame(Animal::class, $this->items()['Dog']->getObjectClass());
    self::assertNull($this->read(Dog::class, 'dog'));
    self::assertNull($this->read(Animal::class, 'dog'));
    self::assertNotNull($this->read(Animal::class, 'cat'));
    self::assertCount(1, $this->doctrine->getRepository(Animal::class)->findAll());
  }

  public function testTheInheritanceWithATableByClass(): void
  {
    $this->save(new Vehicle('bike'), $car = new Car('car'));
    $this->trash->trash($car);

    self::assertNull($this->read(Car::class, 'car'));
    self::assertNull($this->read(Vehicle::class, 'car'));
    self::assertNotNull($this->read(Vehicle::class, 'bike'));
    self::assertCount(1, $this->doctrine->getRepository(Vehicle::class)->findAll());

    self::assertInstanceOf(Car::class, $this->trash->restore($this->items()['Car']));
    self::assertNotNull($this->read(Car::class, 'car'));
  }

  public function testNoConditionForTheOtherEntities(): void
  {
    $sql = $this->doctrine->createQuery('SELECT pin FROM '.Pin::class.' pin')->getSQL();
    self::assertIsString($sql);
    self::assertStringNotContainsString('austral_trash_item', $sql);

    $sql = $this->doctrine->createQuery('SELECT tag FROM '.Tag::class.' tag')->getSQL();
    self::assertIsString($sql);
    self::assertStringContainsString('austral_trash_item', $sql);
  }

  public function testTheEntityManagerNamedByTheApplication(): void
  {
    $this->tearDown();
    $this->start(new CoreKernel(entityManager: 'main'));
    self::assertSame(['main' => 'doctrine.orm.main_entity_manager'], $this->kernel->getContainer()->getParameter('doctrine.entity_managers'));

    $this->assertFiltered();
    $this->save($tag = new Tag('t'));
    $this->trash->trash($tag);
    self::assertNull($this->read(Tag::class, 't'));
  }

  public function testTheScopeSeesTheTrash(): void
  {
    $this->save($article = new Article('a'));
    $this->trash->trash($article);
    $this->doctrine->clear();
    $scope = new FilterScope($this->doctrine);

    self::assertNotNull($scope->withTrash(fn (): ?Article => $this->doctrine->find(Article::class, 'a')));
    $this->assertFiltered();
    $nested = $scope->withTrash(function () use ($scope): int {
      $scope->withTrash(static fn (): null => null);

      return \count($this->doctrine->getRepository(Article::class)->findAll());
    });
    self::assertSame(1, $nested, 'The inner call does not close the outer one.');
    $this->assertFiltered();
  }

  public function testTheScopeIsClosedAfterAnException(): void
  {
    $scope = new FilterScope($this->doctrine);
    $message = null;
    try
    {
      $scope->withTrash(static function (): int {
        throw new \RuntimeException('Expected.');
      });
    }
    catch (\RuntimeException $exception)
    {
      $message = $exception->getMessage();
    }
    self::assertSame('Expected.', $message, 'The exception must reach the caller.');
    $this->assertFiltered();
  }
}
