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
 * Its module has the rights by object: each user sees his documents (OwnerRule).
 */
#[ORM\Table(name: 'document')]
#[ORM\Entity(repositoryClass: CatalogRepository::class)]
class Document extends Element implements TrashableInterface
{
  #[ORM\Column(type: Types::STRING, length: 40)]
  public string $owner = '';

  /**
   * false: the user sees the document, he cannot delete it.
   */
  #[ORM\Column(type: Types::BOOLEAN)]
  public bool $deletable = true;

  public function __construct(string $id = 'new', string $owner = '', bool $deletable = true)
  {
    parent::__construct($id);
    $this->owner = $owner;
    $this->deletable = $deletable;
  }
}
