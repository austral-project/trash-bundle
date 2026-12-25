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

namespace Austral\TrashBundle\Tests\Bridge\Seo;

use Austral\Contracts\Enum\PublicationStatus;
use Austral\SeoBundle\Context\UrlContext;
use Austral\SeoBundle\Context\UrlContextProviderInterface;
use Austral\SeoBundle\Index\UrlIndex;
use Austral\SeoBundle\Repository\UrlParameterRepository;
use Austral\TrashBundle\Bridge\Seo\UrlStatusListener;
use Austral\TrashBundle\Tests\Fixtures\Site\Page;
use Austral\TrashBundle\Tests\Fixtures\Site\Product;
use Austral\TrashBundle\Tests\Fixtures\Site\UrlParameter;
use Austral\TrashBundle\Tests\Fixtures\SiteKernel;
use Austral\TrashBundle\Tests\TrashTestCase;

/**
 * The URLs of the objects in the trash are unpublished, then get their status back.
 */
final class UrlStatusTest extends TrashTestCase
{
  protected function setUp(): void
  {
    $this->start(new SiteKernel());
    $parent = new Page('parent');
    $this->save(new Page('other'), $parent, new Page('child', $parent));
    foreach ($this->urls() as $url)
    {
      $url->setStatus('fr' === $url->getLanguage() ? PublicationStatus::Published : PublicationStatus::Unpublished);
    }
    $this->doctrine->flush();
    self::assertSame(['child', 'other', 'parent'], $this->published());
  }

  public function testTheUrlsAreUnpublishedThenPublishedAgain(): void
  {
    $item = $this->trash->trash($this->page('parent'));

    self::assertSame(['other'], $this->published());
    self::assertNotSame([], $item->getData(UrlStatusListener::DATA));

    $this->trash->restore($this->items()['Parent']);
    self::assertSame(['child', 'other', 'parent'], $this->published());
    foreach ($this->urls() as $url)
    {
      self::assertSame('fr' === $url->getLanguage(), $url->isPublished(), 'The English URLs were not published: they stay so.');
    }
  }

  public function testTheIndexAndTheSitemap(): void
  {
    $index = $this->kernel->getContainer()->get('test.url_index');
    self::assertInstanceOf(UrlIndex::class, $index);
    $context = $this->context();
    self::assertTrue($index->find(Page::class, 'parent', $context)?->isPublished());

    $this->trash->trash($this->page('parent'));

    self::assertFalse($index->find(Page::class, 'parent', $context)->isPublished());
    $repository = $this->doctrine->getRepository(UrlParameter::class);
    self::assertInstanceOf(UrlParameterRepository::class, $repository);
    self::assertSame(['other'], array_column($repository->selectSitemapRows($context, 0, 10), 'objectId'));
  }

  /**
   * Only the URLs unpublished by the trash are published again.
   */
  public function testAUrlUnpublishedBeforeTheTrash(): void
  {
    foreach ($this->urls() as $url)
    {
      if ('parent' === $url->getObjectId())
      {
        $url->setStatus(PublicationStatus::Unpublished);
      }
    }
    $this->doctrine->flush();

    $this->trash->restore($this->trash->trash($this->page('parent')));

    self::assertSame(['child', 'other'], $this->published());
  }

  public function testThePurgeDeletesTheUrls(): void
  {
    $this->trash->purge($this->trash->trash($this->page('parent')));

    self::assertSame(['other'], array_values(array_unique(array_map(static fn (UrlParameter $url): string => (string) $url->getObjectId(), $this->urls()))));
    self::assertSame(1, $this->rows('page'));
  }

  /**
   * No URL for this entity: nothing is remembered. Its translations are not references, and are deleted with it.
   */
  public function testATranslatedObjectWithoutUrl(): void
  {
    $this->save($product = new Product('product')->translate('fr')->translate('en'));

    $item = $this->trash->trash($product);
    self::assertSame([], $item->getData(UrlStatusListener::DATA));
    self::assertSame(1, $this->rows('austral_trash_item'));
    self::assertNull($this->read(Product::class, 'product'));

    $restored = $this->trash->restore($item);
    self::assertInstanceOf(Product::class, $restored);
    self::assertCount(2, $restored->getTranslatesByLanguage());
    $this->trash->purge($this->trash->trash($restored));
    self::assertSame(0, $this->rows('product'));
    self::assertSame(0, $this->rows('product_translate'));
  }

  private function page(string $id): Page
  {
    $page = $this->doctrine->find(Page::class, $id);
    self::assertNotNull($page);

    return $page;
  }

  /**
   * @return list<UrlParameter>
   */
  private function urls(): array
  {
    return $this->doctrine->getRepository(UrlParameter::class)->findAll();
  }

  /**
   * The ids of the pages with a published URL in the database, sorted.
   *
   * @return list<string>
   */
  private function published(): array
  {
    $this->doctrine->clear();
    $ids = array_map(static fn (UrlParameter $url): string => (string) $url->getObjectId(), array_filter($this->urls(), static fn (UrlParameter $url): bool => $url->isPublished()));
    sort($ids);

    return $ids;
  }

  private function context(): UrlContext
  {
    $contexts = $this->kernel->getContainer()->get('test.url_contexts');
    self::assertInstanceOf(UrlContextProviderInterface::class, $contexts);

    return array_find([...$contexts->getContexts()], static fn (UrlContext $context): bool => 'fr' === $context->language) ?? self::fail('No French context.');
  }
}
