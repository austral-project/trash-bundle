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

namespace Austral\TrashBundle\Bridge\ElasticSearch;

use Austral\Contracts\Entity\EntityInterface;
use Austral\ElasticSearchBundle\Configuration\ElasticSearchConfiguration;
use Austral\ElasticSearchBundle\Event\ElasticSearchSelectObjectsEvent;
use Austral\ElasticSearchBundle\Services\ElasticSearch;
use Austral\SeoBundle\Mapping\UrlObjectRegistry;
use Austral\TrashBundle\Event\TrashEvent;
use Austral\TrashBundle\Trash\TrashManager;

/**
 * Austral Search Index Listener.
 *
 * An object put in the trash or restored is not changed: elastic-search-bundle, which follows the entities saved by
 * Doctrine, does not see it. Its documents are deleted from the index (TrashEvents::TRASHED) and written again
 * (TrashEvents::RESTORED), for each object of the group.
 *
 * An object in the trash that is saved (a reference set to null...) is not indexed again: it is taken out of the
 * objects to index (austral.elastic_search.select.objects).
 *
 * The objects with URLs have a document by URL, written and deleted by seo-bundle when the status of the URL changes
 * (UrlStatusListener of the bridge with seo-bundle): nothing to do here for them.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class SearchIndexListener
{
  /**
   * SearchIndexListener constructor
   *
   * @param ElasticSearch                  $elasticSearch
   * @param ElasticSearchConfiguration     $configuration
   * @param TrashManager                   $trash
   * @param UrlObjectRegistry<object>|null $urlObjects    seo-bundle is optional
   */
  public function __construct(
    private readonly ElasticSearch $elasticSearch,
    private readonly ElasticSearchConfiguration $configuration,
    private readonly TrashManager $trash,
    private readonly ?UrlObjectRegistry $urlObjects = null,
  ) {
  }

  /**
   * onTrashed
   *
   * @param TrashEvent $event
   *
   * @return void
   */
  public function onTrashed(TrashEvent $event): void
  {
    if (null !== ($object = $this->indexedObject($event)))
    {
      $this->elasticSearch->deleteObject($object);
    }
  }

  /**
   * onRestored
   *
   * @param TrashEvent $event
   *
   * @return void
   */
  public function onRestored(TrashEvent $event): void
  {
    if (null !== ($object = $this->indexedObject($event)))
    {
      $this->elasticSearch->createOrUpdateObject($object);
    }
  }

  /**
   * onSelectObjects
   *
   * @param ElasticSearchSelectObjectsEvent $event
   *
   * @return void
   */
  public function onSelectObjects(ElasticSearchSelectObjectsEvent $event): void
  {
    $class = $event->getEntityClass();
    $objectsToHydrate = $event->getObjectsToHydrate();
    if ([] === $objectsToHydrate || !class_exists($class) || !$this->trash->supports($class))
    {
      return;
    }
    $ids = [];
    foreach ($objectsToHydrate as $objectToHydrate)
    {
      $ids[$objectToHydrate->getObject()->getId()] = true;
    }
    $trashed = array_flip($this->trash->trashedIds($class, array_map(strval(...), array_keys($ids))));
    foreach ([] === $trashed ? [] : $objectsToHydrate as $key => $objectToHydrate)
    {
      if (isset($trashed[$objectToHydrate->getObject()->getId()]))
      {
        unset($objectsToHydrate[$key]);
      }
    }
    $event->setObjectsToHydrate($objectsToHydrate);
  }

  /**
   * indexedObject
   *
   * @param TrashEvent $event
   *
   * @return EntityInterface<object>|null Null when there is nothing to do: Elasticsearch disabled, object with URLs
   */
  private function indexedObject(TrashEvent $event): ?EntityInterface
  {
    $object = $event->object;
    if (!$object instanceof EntityInterface || !$this->configuration->get('enabled') || $this->urlObjects?->isMapped($object))
    {
      return null;
    }

    return $object;
  }
}
