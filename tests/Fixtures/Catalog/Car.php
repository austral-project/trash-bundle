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

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Child of an inheritance with a table by class.
 */
#[ORM\Table(name: 'car')]
#[ORM\Entity]
class Car extends Vehicle
{
  #[ORM\Column(type: Types::INTEGER)]
  public int $doors = 4;
}
