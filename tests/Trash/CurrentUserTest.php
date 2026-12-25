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

namespace Austral\TrashBundle\Tests\Trash;

use Austral\TrashBundle\Tests\Fixtures\Security\User;
use Austral\TrashBundle\Trash\CurrentUser;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Who puts an object in the trash.
 */
final class CurrentUserTest extends TestCase
{
  public function testWithoutSecurityNorUser(): void
  {
    foreach ([new CurrentUser(), new CurrentUser(new TokenStorage())] as $currentUser)
    {
      self::assertNull($currentUser->getId());
      self::assertNull($currentUser->getName());
    }
  }

  public function testAUserOfSecurityBundle(): void
  {
    $user = new User();
    $user->setUsername('jane')->setEmail('jane@austral.dev')->setFirstname('Jane');

    $currentUser = $this->loggedIn($user);

    self::assertSame($user->getId(), $currentUser->getId());
    self::assertSame((string) $user, $currentUser->getName());
  }

  public function testAnotherUser(): void
  {
    $currentUser = $this->loggedIn(new InMemoryUser('api', null));

    self::assertNull($currentUser->getId());
    self::assertSame('api', $currentUser->getName());
  }

  private function loggedIn(UserInterface $user): CurrentUser
  {
    $storage = new TokenStorage();
    $storage->setToken(new UsernamePasswordToken($user, 'main'));

    return new CurrentUser($storage);
  }
}
