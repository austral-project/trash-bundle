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

namespace Austral\TrashBundle\Tests\Bridge\Admin;

use Austral\AdminBundle\Configuration\ConfigurationCheck;
use Austral\AdminBundle\Event\AdminEvents;
use Austral\AdminBundle\Event\ConfigurationCheckEvent;
use Austral\TrashBundle\Filter\TrashFilter;
use Austral\TrashBundle\Tests\Fixtures\Catalog\Article;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * The trash in the page of the configuration.
 */
final class ConfigurationCheckTest extends AdminWebTestCase
{
  public function testTheTrashEnabled(): void
  {
    $this->save(new Article('a'));
    $this->trashObject(Article::class, 'a', 'articles');

    $checks = $this->checks();

    self::assertSame(ConfigurationCheck::STATUS_SUCCESS, $checks['trash_enabled']->status);
    self::assertSame(ConfigurationCheck::STATUS_SUCCESS, $checks['trash_filter']->status);
    self::assertSame(ConfigurationCheck::STATUS_INFO, $checks['trash_items']->status);
    self::assertSame('1', $checks['trash_items']->value);
    self::assertArrayNotHasKey('trash_modules', $checks);
  }

  public function testTheHiddenObjectsAndTheUnknownModules(): void
  {
    $this->start(['enabled' => false, 'modules' => ['exclude' => ['articles', 'unknown']]]);
    $this->save(new Article('a'));
    $this->trashObject(Article::class, 'a', 'articles');

    $checks = $this->checks();

    self::assertNotSame(ConfigurationCheck::STATUS_SUCCESS, $checks['trash_enabled']->status);
    self::assertSame(ConfigurationCheck::STATUS_WARNING, $checks['trash_items']->status);
    self::assertSame(ConfigurationCheck::STATUS_WARNING, $checks['trash_modules']->status);
    self::assertSame(['unknown'], $checks['trash_modules']->value);
  }

  public function testWithoutTheFilterNorTheTable(): void
  {
    $this->doctrine()->getFilters()->disable(TrashFilter::NAME);
    $this->doctrine()->getConnection()->executeStatement('DROP TABLE austral_trash_item');

    $checks = $this->checks();

    self::assertSame(ConfigurationCheck::STATUS_ERROR, $checks['trash_filter']->status);
    self::assertSame(ConfigurationCheck::STATUS_ERROR, $checks['trash_table']->status);
  }

  public function testThePage(): void
  {
    $this->login('root');

    $this->page('/status-configuration');

    $this->assertPageContains('Items in the trash');
  }

  /**
   * @return array<string, ConfigurationCheck>
   */
  private function checks(): array
  {
    $dispatcher = static::getContainer()->get('event_dispatcher');
    self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
    $event = $dispatcher->dispatch(new ConfigurationCheckEvent(Request::create('/')), AdminEvents::CONFIGURATION_CHECK);

    return array_column($event->getChecksByCategory()['trash'] ?? [], null, 'key');
  }
}
