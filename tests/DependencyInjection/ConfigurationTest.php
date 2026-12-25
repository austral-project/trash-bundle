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

namespace Austral\TrashBundle\Tests\DependencyInjection;

use Austral\TrashBundle\DependencyInjection\Configuration;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;

final class ConfigurationTest extends TestCase
{
  public function testTheDefaultValues(): void
  {
    self::assertSame([
      'enabled' => true,
      'modules' => ['include' => [], 'exclude' => []],
      'purge' => ['after_days' => 30],
      'entities' => ['item' => 'App\Entity\Austral\TrashBundle\TrashItem'],
    ], $this->process([]));
  }

  public function testTheValuesOfTheApplication(): void
  {
    self::assertSame([
      'enabled' => false,
      'modules' => ['include' => ['website'], 'exclude' => ['website/pages']],
      'purge' => ['after_days' => 0],
      'entities' => ['item' => 'App\Entity\Item'],
    ], $this->process([
      'enabled' => false,
      'modules' => ['include' => ['website'], 'exclude' => ['website/pages']],
      'purge' => ['after_days' => 0],
      'entities' => ['item' => 'App\Entity\Item'],
    ]));
  }

  /**
   * @return iterable<string, array{array<string, mixed>}>
   */
  public static function invalidValues(): iterable
  {
    yield 'negative days' => [['purge' => ['after_days' => -1]]];
    yield 'empty path' => [['modules' => ['include' => ['']]]];
    yield 'no entity' => [['entities' => ['item' => '']]];
    yield 'unknown key' => [['soft_delete' => true]];
  }

  /**
   * @param array<string, mixed> $config
   */
  #[DataProvider('invalidValues')]
  public function testTheInvalidValues(array $config): void
  {
    $this->expectException(InvalidConfigurationException::class);
    $this->process($config);
  }

  /**
   * @param array<string, mixed> $config
   *
   * @return array<string, mixed>
   */
  private function process(array $config): array
  {
    return new Processor()->processConfiguration(new Configuration(), [$config]);
  }
}
