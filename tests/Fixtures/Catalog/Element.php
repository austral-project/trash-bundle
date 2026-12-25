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

use Austral\EntityBundle\Entity\Entity;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Base of the entities of the tests: a chosen id, a name.
 *
 * @extends Entity<object>
 */
#[ORM\MappedSuperclass]
abstract class Element extends Entity implements \Stringable
{
  #[ORM\Column(type: Types::STRING, length: 40)]
  #[ORM\Id]
  protected string $id;

  #[ORM\Column(type: Types::STRING, length: 255)]
  public string $name = '';

  public function __construct(string $id = 'new', ?string $name = null)
  {
    parent::__construct();
    $this->id = $id;
    $this->name = $name ?? ucfirst($id);
  }

  public function __toString(): string
  {
    return $this->name;
  }
}
