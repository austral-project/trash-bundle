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

namespace Austral\TrashBundle\Tests\Fixtures;

use Austral\ElasticSearchBundle\AustralElasticSearchBundle;
use Austral\ElasticSearchBundle\Services\ElasticSearch;
use Austral\EntityBundle\AustralEntityBundle;
use Austral\ToolsBundle\AustralToolsBundle;
use Austral\TrashBundle\AustralTrashBundle;
use Austral\TrashBundle\Tests\Fixtures\Entity\TrashItem;
use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Kernel;

/**
 * Application with the trash alone: no admin, no security, no seo, no cache, and the search only when the test needs it.
 * SQLite in memory, with the foreign keys.
 */
final class CoreKernel extends Kernel
{
  use TemporaryKernelTrait;

  /**
   * @param array<string, mixed> $trash         configuration austral_trash
   * @param string|null          $entityManager name of the entity manager, when the application names it
   * @param bool|null            $search        with elastic-search-bundle, enabled or not
   */
  public function __construct(private readonly array $trash = [], private readonly ?string $entityManager = null, private readonly ?bool $search = null)
  {
    parent::__construct('test', false);
  }

  /**
   * @return array<array-key, mixed>
   */
  protected function variant(): array
  {
    return [$this->trash, $this->entityManager, $this->search];
  }

  public function registerBundles(): iterable
  {
    yield new FrameworkBundle();
    yield new DoctrineBundle();
    yield new AustralToolsBundle();
    yield new AustralEntityBundle();
    yield new AustralTrashBundle();
    if (null !== $this->search)
    {
      yield new AustralElasticSearchBundle();
    }
  }

  public function registerContainerConfiguration(LoaderInterface $loader): void
  {
    $loader->load(function (ContainerBuilder $container): void {
      $container->loadFromExtension('framework', [
        'secret' => 'test',
        'test' => true,
        'http_method_override' => false,
        'handle_all_throwables' => true,
        'php_errors' => ['log' => true],
        'validation' => ['email_validation_mode' => 'html5'],
        'translator' => ['fallbacks' => ['en']],
      ]);
      $mappings = ['mappings' => [
        'Trash' => ['type' => 'attribute', 'dir' => __DIR__.'/Entity', 'prefix' => 'Austral\TrashBundle\Tests\Fixtures\Entity', 'is_bundle' => false],
        'Catalog' => ['type' => 'attribute', 'dir' => __DIR__.'/Catalog', 'prefix' => 'Austral\TrashBundle\Tests\Fixtures\Catalog', 'is_bundle' => false],
      ]];
      $container->loadFromExtension('doctrine', [
        'dbal' => ['driver' => 'pdo_sqlite', 'memory' => true],
        'orm' => null === $this->entityManager ? $mappings : ['default_entity_manager' => $this->entityManager, 'entity_managers' => [$this->entityManager => $mappings]],
      ]);
      $container->loadFromExtension('austral_trash', ['entities' => ['item' => TrashItem::class]] + $this->trash);
      if (null !== $this->search)
      {
        $container->loadFromExtension('austral_elastic_search', ['enabled' => $this->search]);
        $container->register(ElasticSearch::class, RecordingElasticSearch::class);
      }
      $container->register('clock', FrozenClock::class)->setArguments(['2026-12-01 10:00:00'])->setPublic(true);
    });
  }
}
