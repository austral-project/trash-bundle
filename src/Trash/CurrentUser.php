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

namespace Austral\TrashBundle\Trash;

use Austral\Contracts\Entity\EntityInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Austral Current User.
 *
 * The logged in user, for the items of the trash; nobody in the console and in the workers.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class CurrentUser
{
  /**
   * CurrentUser constructor
   *
   * @param TokenStorageInterface|null $tokenStorage symfony/security-core is optional
   */
  public function __construct(private readonly ?TokenStorageInterface $tokenStorage = null)
  {
  }

  /**
   * getId
   * Id of the user, when it is an Austral entity.
   *
   * @return string|null
   */
  public function getId(): ?string
  {
    $user = $this->user();

    return $user instanceof EntityInterface ? $user->getId() : null;
  }

  /**
   * getName
   * The user as a text, its identifier when it is not an Austral entity.
   *
   * @return string|null
   */
  public function getName(): ?string
  {
    $user = $this->user();
    $name = $user instanceof EntityInterface ? (string) $user : '';

    return '' !== $name ? $name : $user?->getUserIdentifier();
  }

  /**
   * user
   *
   * @return UserInterface|null
   */
  private function user(): ?UserInterface
  {
    return $this->tokenStorage?->getToken()?->getUser();
  }
}
