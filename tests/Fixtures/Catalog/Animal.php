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
 * Root of an inheritance in one table, without trash: only the dogs have it.
 */
#[ORM\DiscriminatorColumn(name: 'kind', type: Types::STRING, length: 20)]
#[ORM\DiscriminatorMap(['animal' => self::class, 'dog' => Dog::class])]
#[ORM\InheritanceType('SINGLE_TABLE')]
#[ORM\Table(name: 'animal')]
#[ORM\Entity]
class Animal extends Element
{
}
