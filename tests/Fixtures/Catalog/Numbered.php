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

namespace Austral\TrashBundle\Tests\Fixtures\Catalog;

use Austral\Contracts\Trash\TrashableInterface;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * An integer id, no interface of entity-bundle, no text.
 */
#[ORM\Table(name: 'numbered')]
#[ORM\Entity]
class Numbered implements TrashableInterface
{
  #[ORM\Column(type: Types::INTEGER)]
  #[ORM\GeneratedValue]
  #[ORM\Id]
  public ?int $id = null;
}
