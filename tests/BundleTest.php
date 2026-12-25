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

use Austral\TrashBundle\AustralTrashBundle;
use Austral\TrashBundle\DependencyInjection\AustralTrashExtension;
use Austral\TrashBundle\DependencyInjection\Compiler\CacheResultKeyPass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * The bundle: its extension, its compiler pass and its resources at the root of the package.
 */
final class BundleTest extends TestCase
{
  public function testTheBundleAddsItsExtensionAndItsPass(): void
  {
    $bundle = new AustralTrashBundle();
    $container = new ContainerBuilder();
    $bundle->build($container);

    self::assertInstanceOf(AustralTrashExtension::class, $bundle->getContainerExtension());
    self::assertSame('austral_trash', $bundle->getContainerExtension()->getAlias());
    $passes = array_filter($container->getCompilerPassConfig()->getPasses(), static fn ($pass): bool => $pass instanceof CacheResultKeyPass);
    self::assertCount(1, $passes);
  }

  public function testThePathIsTheRootOfThePackage(): void
  {
    self::assertSame(\dirname(__DIR__), new AustralTrashBundle()->getPath());
  }

  /**
   * @return iterable<string, array{string}>
   */
  public static function resourceFiles(): iterable
  {
    foreach (['config/services.yaml', 'config/bridge/admin.yaml', 'config/bridge/cache.yaml', 'config/bridge/elastic_search.yaml', 'config/bridge/seo.yaml', 'translations/austral.en.yaml', 'translations/austral.fr.yaml'] as $file)
    {
      yield $file => [$file];
    }
  }

  #[DataProvider('resourceFiles')]
  public function testTheResourcesAreAtTheRootOfThePackage(string $file): void
  {
    self::assertFileExists(new AustralTrashBundle()->getPath().'/'.$file);
  }
}
