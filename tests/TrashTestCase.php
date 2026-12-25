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

namespace Austral\TrashBundle\Tests;

use Austral\TrashBundle\Entity\Interfaces\TrashItemInterface;
use Austral\TrashBundle\Exception\TrashRefusedException;
use Austral\TrashBundle\Filter\TrashFilter;
use Austral\TrashBundle\Purge\TrashPurger;
use Austral\TrashBundle\Tests\Fixtures\CoreKernel;
use Austral\TrashBundle\Tests\Fixtures\Entity\TrashItem;
use Austral\TrashBundle\Tests\Fixtures\ExceptionHandlersTrait;
use Austral\TrashBundle\Tests\Fixtures\FrozenClock;
use Austral\TrashBundle\Trash\TrashManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * The trash in an application, on an empty database in memory with its foreign keys.
 */
abstract class TrashTestCase extends TestCase
{
  use ExceptionHandlersTrait;

  protected KernelInterface $kernel;
  protected EntityManagerInterface $doctrine;
  protected TrashManager $trash;

  protected function setUp(): void
  {
    $this->start(new CoreKernel());
  }

  protected function tearDown(): void
  {
    $this->kernel->shutdown();
    self::restoreExceptionHandlers();
  }

  protected function start(KernelInterface $kernel): void
  {
    $kernel->boot();
    $this->kernel = $kernel;
    $doctrine = $kernel->getContainer()->get('doctrine.orm.entity_manager');
    self::assertInstanceOf(EntityManagerInterface::class, $doctrine);
    $trash = $kernel->getContainer()->get('austral.trash.manager');
    self::assertInstanceOf(TrashManager::class, $trash);
    $this->doctrine = $doctrine;
    $this->trash = $trash;
    $doctrine->getConnection()->executeStatement('PRAGMA foreign_keys = ON');
    new SchemaTool($doctrine)->createSchema($doctrine->getMetadataFactory()->getAllMetadata());
  }

  protected function save(object ...$objects): void
  {
    foreach ($objects as $object)
    {
      $this->doctrine->persist($object);
    }
    $this->doctrine->flush();
  }

  /**
   * The object read again from the database, null when it is in the trash.
   *
   * @template T of object
   *
   * @param class-string<T> $class
   *
   * @return T|null
   */
  protected function read(string $class, string|int $id): ?object
  {
    $this->doctrine->clear();

    return $this->doctrine->find($class, $id);
  }

  /**
   * The items of the trash by label, sorted by label.
   *
   * @return array<string, TrashItemInterface>
   */
  protected function items(): array
  {
    $items = [];
    foreach ($this->doctrine->getRepository(TrashItem::class)->findAll() as $item)
    {
      $items[$item->getLabel()] = $item;
    }
    ksort($items);

    return $items;
  }

  /**
   * The rows of a table, whatever the filter.
   */
  protected function rows(string $table): int
  {
    return (int) $this->doctrine->getConnection()->fetchOne("SELECT COUNT(*) FROM {$table}");
  }

  /**
   * The exception of an action that the trash must refuse.
   */
  protected function refused(\Closure $action): TrashRefusedException
  {
    try
    {
      $action();
    }
    catch (TrashRefusedException $exception)
    {
      return $exception;
    }
    self::fail('The trash refused nothing.');
  }

  protected function purger(): TrashPurger
  {
    $purger = $this->kernel->getContainer()->get('austral.trash.purger');
    self::assertInstanceOf(TrashPurger::class, $purger);

    return $purger;
  }

  protected function now(string $now): void
  {
    $clock = $this->kernel->getContainer()->get('clock');
    self::assertInstanceOf(FrozenClock::class, $clock);
    $clock->setNow($now);
  }

  protected function assertFiltered(): void
  {
    $manager = $this->kernel->getContainer()->get('doctrine.orm.entity_manager');
    self::assertInstanceOf(EntityManagerInterface::class, $manager);
    self::assertTrue($manager->getFilters()->isEnabled(TrashFilter::NAME), 'The filter of the trash must be back.');
  }
}
