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

namespace Austral\TrashBundle\Filter;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping\ClassMetadata;

/**
 * Austral Object Identifier.
 *
 * The identifiers of the entities that the trash can keep: one field, a string, a GUID or an integer. The item keeps it
 * as a string: the filter compares both, with a cast in SQL when the column is not a string. The composite and the
 * binary identifiers (type "uuid" of Symfony on MySQL) are not supported: these entities never go to the trash.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ObjectIdentifier
{
  /**
   * Types whose column is a string on every database.
   */
  private const array STRING_TYPES = [Types::STRING, Types::ASCII_STRING];

  /**
   * Types cast to a string.
   */
  private const array CAST_TYPES = [Types::INTEGER, Types::SMALLINT, Types::BIGINT];

  /**
   * isSupported
   *
   * @param ClassMetadata<object> $metadata
   *
   * @return bool
   */
  public static function isSupported(ClassMetadata $metadata): bool
  {
    $field = $metadata->getIdentifierFieldNames()[0] ?? null;

    return !$metadata->isIdentifierComposite
      && null !== $field
      && $metadata->hasField($field)
      && \in_array($metadata->getTypeOfField($field), [...self::STRING_TYPES, ...self::CAST_TYPES, Types::GUID], true);
  }

  /**
   * of
   * The identifier of an object, as kept by its item; null when it has none yet.
   *
   * @param object                $object
   * @param ClassMetadata<object> $metadata
   *
   * @return string|null
   */
  public static function of(object $object, ClassMetadata $metadata): ?string
  {
    $id = array_values($metadata->getIdentifierValues($object))[0] ?? null;

    return \is_scalar($id) && '' !== (string) $id ? (string) $id : null;
  }

  /**
   * sql
   * The identifier column as a string.
   *
   * @param ClassMetadata<object> $metadata
   * @param string                $tableAlias
   * @param AbstractPlatform      $platform
   *
   * @return string
   */
  public static function sql(ClassMetadata $metadata, string $tableAlias, AbstractPlatform $platform): string
  {
    $mapping = $metadata->getFieldMapping($metadata->getSingleIdentifierFieldName());
    $column = $tableAlias.'.'.($mapping->quoted ? $platform->quoteSingleIdentifier($mapping->columnName) : $mapping->columnName);

    return self::cast($column, $mapping->type, $platform);
  }

  /**
   * cast
   * An SQL expression of the identifier as a string.
   *
   * @param string           $sql
   * @param string           $type     type of the field
   * @param AbstractPlatform $platform
   *
   * @return string
   */
  public static function cast(string $sql, string $type, AbstractPlatform $platform): string
  {
    if (\in_array($type, self::STRING_TYPES, true) || (Types::GUID === $type && !$platform instanceof PostgreSQLPlatform))
    {
      return $sql;
    }

    // MySQL: in ASCII, the collation of the column of the items is always the one used by the comparison
    return $platform instanceof AbstractMySQLPlatform ? "CAST({$sql} AS CHAR(40) CHARACTER SET ascii)" : "CAST({$sql} AS VARCHAR(40))";
  }
}
