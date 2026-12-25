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

use Doctrine\ORM\Query\Lexer;
use Doctrine\ORM\Query\Parameter;
use Doctrine\ORM\Query\TokenType;
use Doctrine\ORM\QueryBuilder;

/**
 * Austral Subquery Merger.
 *
 * Makes a query a subquery of another one: DQL has one namespace for the aliases and the parameters of a query and of
 * its subqueries, while every query of the admin has the alias "root". The aliases and the parameters of the subquery get
 * a prefix, and its parameters are given to the query.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class SubqueryMerger
{
  /**
   * merge
   *
   * @param QueryBuilder $query    receives the parameters
   * @param QueryBuilder $subquery
   * @param string       $prefix   unique in the query
   *
   * @return string DQL of the subquery
   */
  public function merge(QueryBuilder $query, QueryBuilder $subquery, string $prefix): string
  {
    $dql = $subquery->getDQL();
    $tokens = $this->tokens($dql);
    $aliases = $this->aliases($tokens);
    $parameters = [];
    // From the end: the positions of the tokens before do not change
    foreach (array_reverse($tokens, true) as $index => $token)
    {
      $replacement = null;
      if (TokenType::T_INPUT_PARAMETER === $token['type'])
      {
        $parameters[substr($token['value'], 1)] = true;
        $replacement = ":{$prefix}_".substr($token['value'], 1);
      }
      elseif (isset($aliases[$token['value']]) && TokenType::T_IDENTIFIER === $token['type'] && TokenType::T_DOT !== ($tokens[$index - 1]['type'] ?? null) && TokenType::T_OPEN_PARENTHESIS !== ($tokens[$index + 1]['type'] ?? null))
      {
        $replacement = "{$prefix}_{$token['value']}";
      }
      if (null !== $replacement)
      {
        $dql = substr_replace($dql, $replacement, $token['position'], \strlen($token['value']));
      }
    }
    /** @var Parameter $parameter */
    foreach ($subquery->getParameters() as $parameter)
    {
      if (isset($parameters[$parameter->getName()]))
      {
        $query->setParameter("{$prefix}_{$parameter->getName()}", $parameter->getValue(), $parameter->getType());
      }
    }

    return $dql;
  }

  /**
   * tokens
   *
   * @param string $dql
   *
   * @return list<array{type: TokenType|null, value: string, position: int}>
   */
  private function tokens(string $dql): array
  {
    $lexer = new Lexer($dql);
    $lexer->moveNext();
    $tokens = [];
    while (null !== ($token = $lexer->lookahead))
    {
      $tokens[] = ['type' => $token->type, 'value' => (string) $token->value, 'position' => $token->position];
      $lexer->moveNext();
    }

    return $tokens;
  }

  /**
   * aliases
   * The aliases declared in the clauses FROM and JOIN: after the name of a class or the path of an association.
   *
   * @param list<array{type: TokenType|null, value: string, position: int}> $tokens
   *
   * @return array<string, true>
   */
  private function aliases(array $tokens): array
  {
    $aliases = [];
    foreach ($tokens as $index => $token)
    {
      if (TokenType::T_FROM !== $token['type'] && TokenType::T_JOIN !== $token['type'])
      {
        continue;
      }
      do
      {
        // The comma of "FROM First first, Second second", or the clause itself
        ++$index;
        while (TokenType::T_DOT === ($tokens[$index + 1]['type'] ?? null))
        {
          $index += 2;
        }
        ++$index;
        $index += TokenType::T_AS === ($tokens[$index]['type'] ?? null) ? 1 : 0;
        if (TokenType::T_IDENTIFIER !== ($tokens[$index]['type'] ?? null))
        {
          break;
        }
        $aliases[$tokens[$index]['value']] = true;
        ++$index;
      }
      while (TokenType::T_FROM === $token['type'] && TokenType::T_COMMA === ($tokens[$index]['type'] ?? null));
    }

    return $aliases;
  }
}
