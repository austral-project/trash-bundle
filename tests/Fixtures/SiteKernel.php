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

use Austral\CacheBundle\AustralCacheBundle;
use Austral\EntityBundle\AustralEntityBundle;
use Austral\EntityFileBundle\AustralEntityFileBundle;
use Austral\EntityTranslateBundle\AustralEntityTranslateBundle;
use Austral\HttpBundle\AustralHttpBundle;
use Austral\SeoBundle\AustralSeoBundle;
use Austral\SeoBundle\Context\UrlContextProviderInterface;
use Austral\SeoBundle\Index\UrlIndex;
use Austral\ToolsBundle\AustralToolsBundle;
use Austral\TrashBundle\AustralTrashBundle;
use Austral\TrashBundle\Tests\Fixtures\Entity\TrashItem;
use Austral\TrashBundle\Tests\Fixtures\Site\JsonLdMapping;
use Austral\TrashBundle\Tests\Fixtures\Site\JsonLdMappingObject;
use Austral\TrashBundle\Tests\Fixtures\Site\JsonLdMappingTranslate;
use Austral\TrashBundle\Tests\Fixtures\Site\Page;
use Austral\TrashBundle\Tests\Fixtures\Site\Password;
use Austral\TrashBundle\Tests\Fixtures\Site\PasswordList;
use Austral\TrashBundle\Tests\Fixtures\Site\Redirection;
use Austral\TrashBundle\Tests\Fixtures\Site\UrlParameter;
use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\UX\TwigComponent\TwigComponentBundle;

/**
 * A site without admin: the pages have a URL (seo-bundle) and a cache (cache-bundle). The trash is before these bundles
 * in the list: its bridges do not depend on the order.
 */
final class SiteKernel extends Kernel
{
  use TemporaryKernelTrait;

  public function __construct(private readonly bool $cache = true)
  {
    parent::__construct('test', false);
  }

  /**
   * @return array<array-key, mixed>
   */
  protected function variant(): array
  {
    return [$this->cache];
  }

  public function registerBundles(): iterable
  {
    yield new FrameworkBundle();
    yield new TwigBundle();
    yield new TwigComponentBundle();
    yield new DoctrineBundle();
    yield new AustralTrashBundle();
    yield new AustralToolsBundle();
    yield new AustralEntityBundle();
    yield new AustralEntityFileBundle();
    yield new AustralEntityTranslateBundle();
    yield new AustralHttpBundle();
    yield new AustralCacheBundle();
    yield new AustralSeoBundle();
  }

  /**
   * symfony/form is only a dev dependency here: its services of TwigBundle are loaded by hand (AdminKernel::build()).
   */
  protected function build(ContainerBuilder $container): void
  {
    $container->addCompilerPass(new class implements CompilerPassInterface {
      public function process(ContainerBuilder $container): void
      {
        if (!$container->has('form.extension') || $container->has('twig.extension.form'))
        {
          return;
        }
        $configDir = \dirname(new \ReflectionClass(TwigBundle::class)->getFileName() ?: '').'/Resources/config';
        new PhpFileLoader($container, new FileLocator($configDir))->load('form.php');
      }
    }, PassConfig::TYPE_BEFORE_OPTIMIZATION, 20);
  }

  public function registerContainerConfiguration(LoaderInterface $loader): void
  {
    $loader->load(function (ContainerBuilder $container): void {
      foreach ([
        'url_parameter' => UrlParameter::class,
        'redirection' => Redirection::class,
        'password_list' => PasswordList::class,
        'password' => Password::class,
        'json_ld_mapping' => JsonLdMapping::class,
        'json_ld_mapping_translate' => JsonLdMappingTranslate::class,
        'json_ld_mapping_object' => JsonLdMappingObject::class,
      ] as $name => $class)
      {
        $container->setParameter("austral.entity.{$name}.class", $class);
      }
      $container->loadFromExtension('framework', [
        'secret' => 'test',
        'test' => true,
        'http_method_override' => false,
        'handle_all_throwables' => true,
        'php_errors' => ['log' => true],
        'form' => true,
        'csrf_protection' => false,
        'property_access' => true,
        'router' => ['utf8' => true, 'resource' => 'none'],
        'validation' => ['email_validation_mode' => 'html5'],
        'translator' => ['fallbacks' => ['en']],
      ]);
      $container->loadFromExtension('twig_component', ['anonymous_template_directory' => 'components/']);
      $container->loadFromExtension('doctrine', [
        'dbal' => ['driver' => 'pdo_sqlite', 'memory' => true],
        'orm' => ['mappings' => [
          'Trash' => ['type' => 'attribute', 'dir' => __DIR__.'/Entity', 'prefix' => 'Austral\TrashBundle\Tests\Fixtures\Entity', 'is_bundle' => false],
          'Site' => ['type' => 'attribute', 'dir' => __DIR__.'/Site', 'prefix' => 'Austral\TrashBundle\Tests\Fixtures\Site', 'is_bundle' => false],
        ]],
      ]);
      $container->loadFromExtension('austral_trash', ['entities' => ['item' => TrashItem::class]]);
      $container->loadFromExtension('austral_seo', ['languages' => ['fr', 'en']]);
      $container->loadFromExtension('austral_cache', ['enabled' => $this->cache]);
      $container->register('test.result_key', \stdClass::class)->addTag('austral.cache.result_key', ['key' => 'site.menu', 'class' => Page::class]);
      $container->register('logger', NullLogger::class);
      $container->setAlias('test.url_index', UrlIndex::class)->setPublic(true);
      $container->setAlias('test.url_contexts', UrlContextProviderInterface::class)->setPublic(true);
    });
  }
}
