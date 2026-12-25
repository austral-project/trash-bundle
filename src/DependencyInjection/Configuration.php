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

use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

/**
 * Austral Trash Configuration.
 *
 * austral_trash:
 *   enabled:            the deletions of the admin go to the trash (false: they are permanent again; the objects
 *                       already in the trash stay hidden, until they are restored or purged)
 *   modules:            modules of the admin with the trash, by path; a path takes its children with it
 *     include:          only these modules; empty: every module whose entity implements TrashableInterface
 *     exclude:          never these ones
 *   purge:              austral:trash:purge deletes permanently the objects deleted for more than X days
 *   entities:           class of the application (item)
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class Configuration implements ConfigurationInterface
{
  /**
   * {@inheritDoc}
   */
  public function getConfigTreeBuilder(): TreeBuilder
  {
    $treeBuilder = new TreeBuilder('austral_trash');
    $treeBuilder->getRootNode()
      ->addDefaultsIfNotSet()
      ->children()
        ->booleanNode('enabled')->defaultTrue()->info('The deletions of the admin go to the trash')->end()
        ->arrayNode('modules')
          ->addDefaultsIfNotSet()
          ->children()
            ->arrayNode('include')
              ->info('Paths of the modules with the trash (website/pages), their children too; empty: every module whose entity implements TrashableInterface')
              ->scalarPrototype()->cannotBeEmpty()->end()
            ->end()
            ->arrayNode('exclude')
              ->info('Paths of the modules without trash, their children too')
              ->scalarPrototype()->cannotBeEmpty()->end()
            ->end()
          ->end()
        ->end()
        ->arrayNode('purge')
          ->addDefaultsIfNotSet()
          ->children()
            ->integerNode('after_days')->min(0)->defaultValue(30)->info('Days since the deletion; 0: no purge')->end()
          ->end()
        ->end()
        ->arrayNode('entities')
          ->addDefaultsIfNotSet()
          ->children()
            ->scalarNode('item')->cannotBeEmpty()->defaultValue('App\Entity\Austral\TrashBundle\TrashItem')->end()
          ->end()
        ->end()
      ->end();

    return $treeBuilder;
  }
}
