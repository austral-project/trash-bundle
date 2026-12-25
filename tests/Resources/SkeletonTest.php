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

namespace Austral\TrashBundle\Tests\Resources;

use Austral\TrashBundle\Entity\TrashItem;
use Austral\TrashBundle\Tests\TrashTestCase;

/**
 * The entity given to the applications is the one of the tests.
 */
final class SkeletonTest extends TrashTestCase
{
  /**
   * Same attributes (table, constraint, index, repository) as the fixture, which the tests check on a real database.
   */
  public function testTheSkeletonIsTheEntityOfTheTests(): void
  {
    $skeleton = (string) file_get_contents(__DIR__.'/../../src/Skeleton/Entity/TrashItem.php');
    $fixture = (string) file_get_contents(__DIR__.'/../Fixtures/Entity/TrashItem.php');

    self::assertStringContainsString('namespace App\Entity\Austral\TrashBundle;', $skeleton);
    self::assertStringContainsString('class TrashItem extends BaseTrashItem', $skeleton);
    self::assertSame($this->attributes($fixture), $this->attributes($skeleton));
  }

  public function testTheTableAndItsColumns(): void
  {
    $connection = $this->doctrine->getConnection();
    $columns = array_column($connection->fetchAllAssociative("PRAGMA table_info('".TrashItem::TABLE."')"), 'name');
    sort($columns);

    self::assertSame(['data', 'deleted_at', 'deleted_by_id', 'deleted_by_name', 'id', 'label', 'module', 'object_class', 'object_id', 'object_references', 'parent_item_id'], $columns);
    $foreignKeys = $connection->fetchAllAssociative("PRAGMA foreign_key_list('".TrashItem::TABLE."')");
    self::assertCount(1, $foreignKeys);
    self::assertSame('parent_item_id', $foreignKeys[0]['from']);
    self::assertSame('SET NULL', $foreignKeys[0]['on_delete']);
  }

  /**
   * @return list<string>
   */
  private function attributes(string $source): array
  {
    preg_match_all('/^#\[ORM\\\\.+$/m', $source, $matches);

    return $matches[0];
  }
}
