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

namespace Austral\TrashBundle\Query;

use Austral\TrashBundle\Filter\ObjectIdentifier;
use Doctrine\ORM\Query\AST\Functions\FunctionNode;
use Doctrine\ORM\Query\AST\PathExpression;
use Doctrine\ORM\Query\Parser;
use Doctrine\ORM\Query\SqlWalker;
use Doctrine\ORM\Query\TokenType;

/**
 * Austral Trash Id Function.
 *
 * DQL function AUSTRAL_TRASH_ID(alias.id): the identifier of an entity as the items of the trash keep it, a string.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class TrashIdFunction extends FunctionNode
{
  public const string NAME = 'AUSTRAL_TRASH_ID';

  /**
   * @var PathExpression
   */
  private PathExpression $path;

  /**
   * {@inheritDoc}
   */
  public function parse(Parser $parser): void
  {
    $parser->match(TokenType::T_IDENTIFIER);
    $parser->match(TokenType::T_OPEN_PARENTHESIS);
    $this->path = $parser->SingleValuedPathExpression();
    $parser->match(TokenType::T_CLOSE_PARENTHESIS);
  }

  /**
   * {@inheritDoc}
   */
  public function getSql(SqlWalker $sqlWalker): string
  {
    $metadata = $sqlWalker->getMetadataForDqlAlias($this->path->identificationVariable);

    return ObjectIdentifier::cast(
      $this->path->dispatch($sqlWalker),
      (string) $metadata->getTypeOfField((string) $this->path->field),
      $sqlWalker->getConnection()->getDatabasePlatform(),
    );
  }
}
