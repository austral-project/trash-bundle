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

namespace Austral\TrashBundle\DependencyInjection;

use Austral\AdminBundle\DependencyInjection\AdminModulesPrepender;
use Austral\TrashBundle\Entity\Interfaces\TrashItemInterface;
use Austral\TrashBundle\Filter\TrashFilter;
use Austral\TrashBundle\Query\TrashIdFunction;
use Austral\TrashBundle\Query\TrashInFunction;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;

/**
 * Austral Trash Extension.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class AustralTrashExtension extends Extension implements PrependExtensionInterface
{
  /**
   * Services of the optional bundles: name of the bundle => file.
   */
  private const array BRIDGES = [
    'AustralAdminBundle' => 'bridge/admin.yaml',
    'AustralSeoBundle' => 'bridge/seo.yaml',
    'AustralCacheBundle' => 'bridge/cache.yaml',
    'AustralElasticSearchBundle' => 'bridge/elastic_search.yaml',
  ];

  /**
   * {@inheritDoc}
   */
  public function prepend(ContainerBuilder $container): void
  {
    // The filter, the interface of the association and the module of the admin are added before the configuration of the
    // application: the trash works without its recipe.
    if (class_exists(AdminModulesPrepender::class))
    {
      AdminModulesPrepender::prepend($container, __DIR__.'/../Bridge/Admin/austral_admin.yaml');
    }
    if (!$container->hasExtension('doctrine'))
    {
      return;
    }
    $config = $this->processConfiguration(new Configuration(), $container->getExtensionConfig($this->getAlias()));
    // Enabled even with "enabled: false": the objects already in the trash stay hidden
    $options = [
      'filters' => [TrashFilter::NAME => ['class' => TrashFilter::class, 'enabled' => true]],
      'dql' => [
        'string_functions' => [TrashIdFunction::NAME => TrashIdFunction::class],
        'numeric_functions' => [TrashInFunction::NAME => TrashInFunction::class],
      ],
    ];
    $entityManager = $this->defaultEntityManager($container);
    $container->prependExtensionConfig('doctrine', [
      'orm' => [
        'resolve_target_entities' => [TrashItemInterface::class => $config['entities']['item']],
      ] + (null === $entityManager ? $options : ['entity_managers' => [$entityManager => $options]]),
    ]);
  }

  /**
   * load
   *
   * @param array<array-key, mixed> $configs
   * @param ContainerBuilder        $container
   *
   * @return void
   */
  public function load(array $configs, ContainerBuilder $container): void
  {
    $config = $this->processConfiguration(new Configuration(), $configs);
    $container->setParameter('austral.entity.trash_item.class', $config['entities']['item']);
    $container->setParameter('austral_trash.enabled', $config['enabled']);
    $container->setParameter('austral_trash.modules.include', $config['modules']['include']);
    $container->setParameter('austral_trash.modules.exclude', $config['modules']['exclude']);
    $container->setParameter('austral_trash.purge.after_days', $config['purge']['after_days']);

    $loader = new YamlFileLoader($container, new FileLocator(\dirname(__DIR__, 2).'/config'));
    $loader->load('services.yaml');
    foreach (self::BRIDGES as $bundle => $file)
    {
      if ($this->isBundleEnabled($container, $bundle))
      {
        $loader->load($file);
      }
    }
  }

  /**
   * defaultEntityManager
   * Name of the default entity manager when the application gives a name to its entity managers, null when they are
   * configured directly under "doctrine.orm".
   *
   * @param ContainerBuilder $container
   *
   * @return string|null
   */
  private function defaultEntityManager(ContainerBuilder $container): ?string
  {
    $default = null;
    $names = [];
    foreach ($container->getExtensionConfig('doctrine') as $config)
    {
      $orm = $config['orm'] ?? null;
      $default = \is_string($orm['default_entity_manager'] ?? null) ? $orm['default_entity_manager'] : $default;
      foreach (\is_array($orm['entity_managers'] ?? null) ? array_keys($orm['entity_managers']) : [] as $name)
      {
        $names[] = (string) $name;
      }
    }

    // Without "default_entity_manager", DoctrineBundle takes the first one
    return $default ?? $names[0] ?? null;
  }

  /**
   * isBundleEnabled
   *
   * @param ContainerBuilder $container
   * @param string           $name      name of the bundle in kernel.bundles
   *
   * @return bool
   */
  private function isBundleEnabled(ContainerBuilder $container, string $name): bool
  {
    $bundles = $container->hasParameter('kernel.bundles') ? $container->getParameter('kernel.bundles') : [];

    return \is_array($bundles) && isset($bundles[$name]);
  }

  /**
   * {@inheritDoc}
   */
  public function getNamespace(): string
  {
    return 'https://austral.dev/schema/dic/austral_trash';
  }
}
