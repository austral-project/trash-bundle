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
 * Root of an inheritance with a table by class.
 */
#[ORM\DiscriminatorColumn(name: 'kind', type: Types::STRING, length: 20)]
#[ORM\DiscriminatorMap(['vehicle' => self::class, 'car' => Car::class])]
#[ORM\InheritanceType('JOINED')]
#[ORM\Table(name: 'vehicle')]
#[ORM\Entity]
class Vehicle extends Element implements TrashableInterface
{
}
