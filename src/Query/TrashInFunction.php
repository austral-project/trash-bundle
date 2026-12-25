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

use Austral\TrashBundle\Filter\FilterScope;
use Doctrine\ORM\Query\AST\Functions\FunctionNode;
use Doctrine\ORM\Query\AST\Node;
use Doctrine\ORM\Query\AST\Subselect;
use Doctrine\ORM\Query\Parser;
use Doctrine\ORM\Query\SqlWalker;
use Doctrine\ORM\Query\TokenType;

/**
 * Austral Trash In Function.
 *
 * DQL function AUSTRAL_TRASH_IN(alias.objectId, SELECT ...), to compare to 1: as IN, with a subquery that sees the
 * objects in the trash. The filter is suspended only when the SQL of this subquery is written: the rest of the query
 * stays filtered, whenever it is executed.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class TrashInFunction extends FunctionNode
{
  public const string NAME = 'AUSTRAL_TRASH_IN';

  /**
   * @var Node
   */
  private Node $value;

  /**
   * @var Subselect
   */
  private Subselect $subselect;

  /**
   * {@inheritDoc}
   */
  public function parse(Parser $parser): void
  {
    $parser->match(TokenType::T_IDENTIFIER);
    $parser->match(TokenType::T_OPEN_PARENTHESIS);
    $this->value = $parser->SingleValuedPathExpression();
    $parser->match(TokenType::T_COMMA);
    $this->subselect = $parser->Subselect();
    $parser->match(TokenType::T_CLOSE_PARENTHESIS);
  }

  /**
   * {@inheritDoc}
   */
  public function getSql(SqlWalker $sqlWalker): string
  {
    $value = $this->value->dispatch($sqlWalker);
    $subselect = new FilterScope($sqlWalker->getEntityManager())->withTrash(fn (): string => $this->subselect->dispatch($sqlWalker));

    return "CASE WHEN {$value} IN ({$subselect}) THEN 1 ELSE 0 END";
  }
}
