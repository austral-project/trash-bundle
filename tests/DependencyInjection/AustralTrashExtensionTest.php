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

use Austral\AdminBundle\AustralAdminBundle;
use Austral\CacheBundle\AustralCacheBundle;
use Austral\ElasticSearchBundle\AustralElasticSearchBundle;
use Austral\SeoBundle\AustralSeoBundle;
use Austral\TrashBundle\Bridge\Admin\Listener\ConfigurationCheckListener;
use Austral\TrashBundle\Bridge\Admin\Listener\DeleteListener;
use Austral\TrashBundle\Bridge\Admin\TrashAdmin;
use Austral\TrashBundle\Bridge\Cache\CacheInvalidationListener;
use Austral\TrashBundle\Bridge\ElasticSearch\SearchIndexListener;
use Austral\TrashBundle\Bridge\Seo\UrlStatusListener;
use Austral\TrashBundle\Command\PurgeCommand;
use Austral\TrashBundle\DependencyInjection\AustralTrashExtension;
use Austral\TrashBundle\Entity\Interfaces\TrashItemInterface;
use Austral\TrashBundle\Filter\TrashFilter;
use Austral\TrashBundle\Tests\Fixtures\Entity\TrashItem;
use Austral\TrashBundle\Tests\Fixtures\ExtensionStub;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * The services with and without the optional bundles, and what the bundle adds to Doctrine and to the admin.
 */
final class AustralTrashExtensionTest extends TestCase
{
  private const array BRIDGES = [
    'AustralAdminBundle' => [TrashAdmin::class, DeleteListener::class, ConfigurationCheckListener::class],
    'AustralSeoBundle' => [UrlStatusListener::class],
    'AustralCacheBundle' => [CacheInvalidationListener::class],
    'AustralElasticSearchBundle' => [SearchIndexListener::class],
  ];

  public function testTheServicesAreExplicit(): void
  {
    $container = $this->load([], ['AustralAdminBundle' => AustralAdminBundle::class, 'AustralSeoBundle' => AustralSeoBundle::class, 'AustralCacheBundle' => AustralCacheBundle::class, 'AustralElasticSearchBundle' => AustralElasticSearchBundle::class]);

    foreach ($container->getDefinitions() as $id => $definition)
    {
      if (str_starts_with($id, 'Austral\\'))
      {
        self::assertFalse($definition->isAutowired(), "{$id} is autowired.");
        self::assertFalse($definition->isAutoconfigured(), "{$id} is autoconfigured.");
        self::assertFalse($definition->isPublic(), "{$id} is public: only the austral.* aliases are.");
      }
    }
    foreach (['austral.trash.manager', 'austral.trash.purger', 'austral.entity_manager.trash_item'] as $alias)
    {
      self::assertTrue($container->getAlias($alias)->isPublic(), $alias);
    }
    self::assertSame([['command' => 'austral:trash:purge']], $container->getDefinition(PurgeCommand::class)->getTag('console.command'));
  }

  /**
   * @return iterable<string, array{array<string, class-string>}>
   */
  public static function bundles(): iterable
  {
    yield 'none' => [[]];
    yield 'admin' => [['AustralAdminBundle' => AustralAdminBundle::class]];
    yield 'seo' => [['AustralSeoBundle' => AustralSeoBundle::class]];
    yield 'cache' => [['AustralCacheBundle' => AustralCacheBundle::class]];
    yield 'elastic search' => [['AustralElasticSearchBundle' => AustralElasticSearchBundle::class]];
  }

  /**
   * @param array<string, class-string> $bundles
   */
  #[DataProvider('bundles')]
  public function testEachBridgeNeedsItsBundle(array $bundles): void
  {
    $container = $this->load([], $bundles);

    foreach (self::BRIDGES as $bundle => $services)
    {
      foreach ($services as $service)
      {
        self::assertSame(isset($bundles[$bundle]), $container->hasDefinition($service), $service);
      }
    }
  }

  public function testTheParameters(): void
  {
    $container = $this->load(['enabled' => false, 'modules' => ['include' => ['a'], 'exclude' => ['b']], 'purge' => ['after_days' => 7]]);

    self::assertSame(TrashItem::class, $container->getParameter('austral.entity.trash_item.class'));
    self::assertFalse($container->getParameter('austral_trash.enabled'));
    self::assertSame(['a'], $container->getParameter('austral_trash.modules.include'));
    self::assertSame(['b'], $container->getParameter('austral_trash.modules.exclude'));
    self::assertSame(7, $container->getParameter('austral_trash.purge.after_days'));
  }

  /**
   * Disabled too: the objects already in the trash stay hidden.
   */
  public function testTheFilterIsAlwaysEnabled(): void
  {
    foreach ([true, false] as $enabled)
    {
      $orm = $this->prepend(['enabled' => $enabled])['orm'];
      self::assertSame([TrashFilter::NAME => ['class' => TrashFilter::class, 'enabled' => true]], $orm['filters']);
      self::assertSame([TrashItemInterface::class => TrashItem::class], $orm['resolve_target_entities']);
    }
  }

  /**
   * @return iterable<string, array{array<string, mixed>, string}>
   */
  public static function entityManagers(): iterable
  {
    yield 'the first' => [['entity_managers' => ['main' => [], 'logs' => []]], 'main'];
    yield 'the default' => [['default_entity_manager' => 'site', 'entity_managers' => ['logs' => [], 'site' => []]], 'site'];
  }

  /**
   * @param array<string, mixed> $application
   */
  #[DataProvider('entityManagers')]
  public function testTheFilterOfANamedEntityManager(array $application, string $name): void
  {
    $orm = $this->prepend([], $application)['orm'];

    self::assertArrayNotHasKey('filters', $orm);
    self::assertSame([$name], array_keys($orm['entity_managers']));
    self::assertTrue($orm['entity_managers'][$name]['filters'][TrashFilter::NAME]['enabled']);
  }

  public function testTheModuleOfTheAdmin(): void
  {
    $container = new ContainerBuilder();
    $container->registerExtension(new ExtensionStub('austral_admin'));
    new AustralTrashExtension()->prepend($container);

    $configs = $container->getExtensionConfig('austral_admin');
    self::assertCount(1, $configs);
    self::assertSame(TrashAdmin::class, $configs[0]['modules']['trash']['class']);
  }

  public function testWithoutDoctrineNorAdmin(): void
  {
    $container = new ContainerBuilder();
    new AustralTrashExtension()->prepend($container);

    self::assertSame([], $container->getExtensionConfig('doctrine'));
    self::assertSame([], $container->getExtensionConfig('austral_admin'));
  }

  /**
   * @param array<string, mixed>        $config
   * @param array<string, class-string> $bundles
   */
  private function load(array $config = [], array $bundles = []): ContainerBuilder
  {
    $container = new ContainerBuilder();
    $container->setParameter('kernel.bundles', $bundles);
    new AustralTrashExtension()->load([$config + ['entities' => ['item' => TrashItem::class]]], $container);

    return $container;
  }

  /**
   * What the bundle adds to the configuration of Doctrine.
   *
   * @param array<string, mixed> $config
   * @param array<string, mixed> $orm    of the application
   *
   * @return array<string, mixed>
   */
  private function prepend(array $config, array $orm = []): array
  {
    $container = new ContainerBuilder();
    $container->registerExtension(new ExtensionStub('doctrine'));
    $container->loadFromExtension('doctrine', ['orm' => $orm]);
    $container->prependExtensionConfig('austral_trash', $config + ['entities' => ['item' => TrashItem::class]]);
    new AustralTrashExtension()->prepend($container);

    return $container->getExtensionConfig('doctrine')[0];
  }
}
