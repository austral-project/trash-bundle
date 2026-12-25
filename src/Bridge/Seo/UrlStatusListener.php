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

namespace Austral\TrashBundle\Bridge\Seo;

use Austral\Contracts\Entity\EntityInterface;
use Austral\Contracts\Enum\PublicationStatus;
use Austral\SeoBundle\EntityManager\UrlParameterEntityManager;
use Austral\SeoBundle\Mapping\UrlObjectRegistry;
use Austral\TrashBundle\Event\TrashEvent;

/**
 * Austral Url Status Listener.
 *
 * The URLs of seo-bundle are entities without association to their object: they do not see that it is in the trash. Its
 * published URLs are unpublished with it (TrashEvents::TRASHING) and kept in its item, so that the links, the menus and
 * the sitemap forget them; they are published again when it is restored (TrashEvents::RESTORING), except those whose
 * status was changed in the meantime. Saved with the item: DoctrineListener of seo-bundle invalidates its index.
 *
 * The URLs stay in the database with their paths: a new object cannot take the path of an object in the trash.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class UrlStatusListener
{
  /**
   * Name of the data kept in the item.
   */
  public const string DATA = 'seo';

  /**
   * UrlStatusListener constructor
   *
   * @param UrlParameterEntityManager<object> $urlParameters
   * @param UrlObjectRegistry<object>         $urlObjects
   */
  public function __construct(
    private readonly UrlParameterEntityManager $urlParameters,
    private readonly UrlObjectRegistry $urlObjects,
  ) {
  }

  /**
   * onTrashing
   *
   * @param TrashEvent $event
   *
   * @return void
   */
  public function onTrashing(TrashEvent $event): void
  {
    $object = $event->object;
    if (!$object instanceof EntityInterface || !$this->urlObjects->isMapped($object))
    {
      return;
    }
    $published = [];
    foreach ($this->urlParameters->getRepository()?->selectByObject($this->urlObjects->getObjectClass($object), $object->getId()) ?? [] as $url)
    {
      if ($url->isPublished())
      {
        $published[] = $url->getId();
        $url->setStatus(PublicationStatus::Unpublished);
      }
    }
    $event->item->setData(self::DATA, $published);
  }

  /**
   * onRestoring
   *
   * @param TrashEvent $event
   *
   * @return void
   */
  public function onRestoring(TrashEvent $event): void
  {
    $object = $event->object;
    $published = $event->item->getData(self::DATA);
    if ([] === $published || !$object instanceof EntityInterface)
    {
      return;
    }
    foreach ($this->urlParameters->getRepository()?->selectByObject($this->urlObjects->getObjectClass($object), $object->getId()) ?? [] as $url)
    {
      if (\in_array($url->getId(), $published, true) && PublicationStatus::Unpublished === $url->getStatus())
      {
        $url->setStatus(PublicationStatus::Published);
      }
    }
  }
}
