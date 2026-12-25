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

use Austral\TrashBundle\Filter\ObjectIdentifier;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Platforms\MariaDBPlatform;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping\ClassMetadata;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The id of an object, compared with the text kept by its item.
 */
final class ObjectIdentifierTest extends TestCase
{
  /**
   * @return iterable<string, array{string, AbstractPlatform, string}>
   */
  public static function columns(): iterable
  {
    yield 'text on SQLite' => [Types::STRING, new SQLitePlatform(), 'a0_.id'];
    yield 'text on MySQL' => [Types::STRING, new MySQLPlatform(), 'a0_.id'];
    yield 'text on PostgreSQL' => [Types::STRING, new PostgreSQLPlatform(), 'a0_.id'];
    yield 'GUID on MySQL, a CHAR(36)' => [Types::GUID, new MySQLPlatform(), 'a0_.id'];
    yield 'GUID on PostgreSQL, a native type' => [Types::GUID, new PostgreSQLPlatform(), 'CAST(a0_.id AS VARCHAR(40))'];
    yield 'integer on SQLite' => [Types::INTEGER, new SQLitePlatform(), 'CAST(a0_.id AS VARCHAR(40))'];
    yield 'integer on PostgreSQL' => [Types::BIGINT, new PostgreSQLPlatform(), 'CAST(a0_.id AS VARCHAR(40))'];
    yield 'integer on MySQL' => [Types::INTEGER, new MySQLPlatform(), 'CAST(a0_.id AS CHAR(40) CHARACTER SET ascii)'];
    yield 'integer on MariaDB' => [Types::INTEGER, new MariaDBPlatform(), 'CAST(a0_.id AS CHAR(40) CHARACTER SET ascii)'];
  }

  #[DataProvider('columns')]
  public function testTheColumnByPlatform(string $type, AbstractPlatform $platform, string $sql): void
  {
    self::assertSame($sql, ObjectIdentifier::sql($this->metadata($type), 'a0_', $platform));
  }

  public function testTheSupportedIds(): void
  {
    foreach ([Types::STRING, Types::ASCII_STRING, Types::GUID, Types::INTEGER, Types::SMALLINT, Types::BIGINT] as $type)
    {
      self::assertTrue(ObjectIdentifier::isSupported($this->metadata($type)), $type);
    }
    foreach ([Types::BINARY, Types::DATE_IMMUTABLE, 'uuid'] as $type)
    {
      self::assertFalse(ObjectIdentifier::isSupported($this->metadata($type)), $type);
    }
  }

  public function testNoCompositeId(): void
  {
    $metadata = $this->metadata(Types::STRING);
    $metadata->mapField(['fieldName' => 'language', 'type' => Types::STRING, 'id' => true]);

    self::assertFalse(ObjectIdentifier::isSupported($metadata));
  }

  /**
   * @return ClassMetadata<\stdClass>
   */
  private function metadata(string $type): ClassMetadata
  {
    $metadata = new ClassMetadata(\stdClass::class);
    $metadata->mapField(['fieldName' => 'id', 'type' => $type, 'id' => true]);

    return $metadata;
  }
}
