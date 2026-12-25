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

namespace Austral\TrashBundle\Exception;

/**
 * Austral Trash Refused Exception.
 *
 * The object cannot be put in the trash, restored or permanently deleted, and nothing was changed. The reason is a
 * translation key (domain austral) with its parameters, for the user; the message of the exception is for the
 * developer and the console.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class TrashRefusedException extends \RuntimeException
{
  /**
   * TrashRefusedException constructor
   *
   * @param string               $message
   * @param string               $reason     Translation key, domain austral
   * @param array<string, mixed> $parameters
   * @param \Throwable|null      $previous
   */
  public function __construct(
    string $message,
    private readonly string $reason,
    private readonly array $parameters = [],
    ?\Throwable $previous = null,
  ) {
    parent::__construct($message, 0, $previous);
  }

  /**
   * listOf
   * Entities as a text: "Comment (2), Pin (1)".
   *
   * @param array<class-string, int> $references number of entities by class
   *
   * @return string
   */
  public static function listOf(array $references): string
  {
    $list = [];
    foreach ($references as $class => $count)
    {
      $list[] = \sprintf('%s (%d)', substr((string) strrchr("\\{$class}", '\\'), 1), $count);
    }

    return implode(', ', $list);
  }

  /**
   * getReason
   *
   * @return string
   */
  public function getReason(): string
  {
    return $this->reason;
  }

  /**
   * getParameters
   *
   * @return array<string, mixed>
   */
  public function getParameters(): array
  {
    return $this->parameters;
  }
}
