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

use Austral\SecurityBundle\Entity\Interfaces\UserInterface;
use Austral\TrashBundle\Entity\Interfaces\TrashItemInterface;
use Austral\TrashBundle\Tests\Fixtures\AdminKernel;
use Austral\TrashBundle\Tests\Fixtures\Entity\TrashItem;
use Austral\TrashBundle\Tests\Fixtures\ExceptionHandlersTrait;
use Austral\TrashBundle\Tests\Fixtures\Security\Group;
use Austral\TrashBundle\Tests\Fixtures\Security\Role;
use Austral\TrashBundle\Tests\Fixtures\Security\User;
use Austral\TrashBundle\Trash\TrashManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * The test application on an empty database, with root and an editor whose group gives the roles of the test.
 */
abstract class AdminWebTestCase extends WebTestCase
{
  use ExceptionHandlersTrait;

  protected const string ADMIN = '/austral-admin';

  protected KernelBrowser $client;

  private ?string $token = null;

  /**
   * @param array<string, mixed> $options
   */
  protected static function createKernel(array $options = []): KernelInterface
  {
    return new AdminKernel($options['trash'] ?? [], $options['modules'] ?? []);
  }

  protected function setUp(): void
  {
    $this->start();
  }

  protected function tearDown(): void
  {
    parent::tearDown();
    self::restoreExceptionHandlers();
  }

  /**
   * The application, with another configuration if the test needs it.
   *
   * @param array<string, mixed>                $trash   configuration austral_trash
   * @param array<string, array<string, mixed>> $modules changes of the modules of the admin
   */
  protected function start(array $trash = [], array $modules = []): void
  {
    self::ensureKernelShutdown();
    $this->token = null;
    $this->client = static::createClient(['trash' => $trash, 'modules' => $modules]);
    $this->client->disableReboot();
    $doctrine = $this->doctrine();
    $schemaTool = new SchemaTool($doctrine);
    $metadata = $doctrine->getMetadataFactory()->getAllMetadata();
    $schemaTool->dropSchema($metadata);
    $schemaTool->createSchema($metadata);
    $this->user('root', UserInterface::USER_TYPE_ROOT);
  }

  protected function doctrine(): EntityManagerInterface
  {
    /* @var EntityManagerInterface */
    return static::getContainer()->get('doctrine.orm.entity_manager');
  }

  protected function trash(): TrashManager
  {
    $trash = static::getContainer()->get('austral.trash.manager');
    self::assertInstanceOf(TrashManager::class, $trash);

    return $trash;
  }

  protected function save(object ...$objects): void
  {
    foreach ($objects as $object)
    {
      $this->doctrine()->persist($object);
    }
    $this->doctrine()->flush();
    $this->doctrine()->clear();
  }

  /**
   * An object put in the trash without the admin.
   *
   * @param class-string $class
   */
  protected function trashObject(string $class, string $id, string $module): void
  {
    $object = $this->doctrine()->find($class, $id);
    self::assertNotNull($object);
    $this->trash()->trash($object, $module);
    $this->doctrine()->clear();
  }

  /**
   * The items of the trash by label, sorted by label.
   *
   * @return array<string, TrashItemInterface>
   */
  protected function items(): array
  {
    $this->doctrine()->clear();
    $items = [];
    foreach ($this->doctrine()->getRepository(TrashItem::class)->findAll() as $item)
    {
      $items[$item->getLabel()] = $item;
    }
    ksort($items);

    return $items;
  }

  /**
   * The rows of a table, whatever the filter.
   */
  protected function rows(string $table): int
  {
    return (int) $this->doctrine()->getConnection()->fetchOne("SELECT COUNT(*) FROM {$table}");
  }

  /**
   * @param list<string> $roles
   */
  protected function editor(array $roles): void
  {
    $group = new Group();
    $group->setName('Editors')->setKeyname('editors');
    foreach ($roles as $name)
    {
      $role = new Role();
      $role->setRole($name)->setName($name);
      $this->doctrine()->persist($role);
      $group->addRole($role);
    }
    $this->doctrine()->persist($group);
    $this->user('editor', UserInterface::USER_TYPE_ADMIN)->addGroup($group);
    $this->doctrine()->flush();
  }

  protected function user(string $username, string $type): User
  {
    $user = new User();
    $user->setUsername($username)->setEmail("{$username}@austral.dev")->setIsActive(true)->setTypeUser($type)->setLanguage('en');
    $user->setPassword('secret');
    $this->doctrine()->persist($user);
    $this->doctrine()->flush();

    return $user;
  }

  protected function login(string $username): User
  {
    $user = $this->doctrine()->getRepository(User::class)->findOneBy(['username' => $username]);
    self::assertInstanceOf(User::class, $user);
    $this->client->loginUser($user, 'austral_admin');
    $this->token = null;

    return $user;
  }

  /**
   * A page of the admin, which must be displayed.
   */
  protected function page(string $url): Crawler
  {
    $crawler = $this->client->request('GET', self::ADMIN.$url);
    self::assertResponseIsSuccessful();

    return $crawler;
  }

  /**
   * An action of the admin, with the CSRF token of the page.
   *
   * @param array<string, mixed> $data
   *
   * @return int the status of the response
   */
  protected function post(string $url, array $data = []): int
  {
    $this->client->request('POST', self::ADMIN.$url, $data + ['_token' => $this->csrfToken()]);

    return $this->client->getResponse()->getStatusCode();
  }

  /**
   * As post(), sent by the scripts of the admin: the data of the JSON response.
   *
   * @param array<string, mixed> $data
   *
   * @return array<string, mixed>
   */
  protected function json(string $url, array $data = [], int $status = 200): array
  {
    $this->client->request('POST', self::ADMIN.$url, $data + ['_token' => $this->csrfToken()], [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
    self::assertResponseStatusCodeSame($status);
    $content = json_decode((string) $this->client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
    self::assertIsArray($content);

    return $content;
  }

  /**
   * CSRF token of the admin, read once from a page of the admin.
   */
  protected function csrfToken(): string
  {
    if (null === $this->token)
    {
      $meta = $this->page('/')->filter('meta[name="austral-admin-csrf-token"]');
      self::assertGreaterThan(0, $meta->count(), 'No CSRF token.');
      $this->token = (string) $meta->first()->attr('content');
    }

    return $this->token;
  }

  protected function assertPageContains(string ...$texts): void
  {
    foreach ($texts as $text)
    {
      self::assertTrue(str_contains($this->html(), $text), "Not in the page: {$text}");
    }
  }

  protected function assertPageNotContains(string ...$texts): void
  {
    foreach ($texts as $text)
    {
      self::assertFalse(str_contains($this->html(), $text), "In the page: {$text}");
    }
  }

  /**
   * The source of the page: the texts are escaped in it, as in the attributes of the confirmations.
   */
  protected function html(): string
  {
    return (string) $this->client->getResponse()->getContent();
  }
}
