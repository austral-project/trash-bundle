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

namespace Austral\TrashBundle\Tests\Fixtures\Site;

use Austral\Contracts\Trash\TrashableInterface;
use Austral\EntityBundle\Entity\Entity;
use Austral\SeoBundle\Attribute\UrlParameterObject;
use Austral\SeoBundle\Entity\Interfaces\TreePageInterface;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Page of the site: its URL is under the one of its parent.
 *
 * @extends Entity<object>
 *
 * @implements TreePageInterface<object>
 */
#[ORM\Table(name: 'page')]
#[ORM\Entity(repositoryClass: PageRepository::class)]
#[UrlParameterObject(methodGenerateLastPath: 'getName', methodUrlName: 'getName')]
class Page extends Entity implements TrashableInterface, TreePageInterface, \Stringable
{
  #[ORM\Column(type: Types::STRING, length: 40)]
  #[ORM\Id]
  protected string $id;

  #[ORM\Column(type: Types::STRING, length: 255)]
  protected string $name = '';

  #[ORM\ManyToOne(targetEntity: self::class)]
  #[ORM\JoinColumn(name: 'parent_id', nullable: true, onDelete: 'CASCADE')]
  protected ?Page $parent = null;

  public function __construct(string $id = 'new', ?Page $parent = null)
  {
    parent::__construct();
    $this->id = $id;
    $this->name = ucfirst($id);
    $this->parent = $parent;
  }

  public function __toString(): string
  {
    return $this->name;
  }

  public function getName(): string
  {
    return $this->name;
  }

  public function getTreePageParent(?string $domainId = null): ?TreePageInterface
  {
    return $this->parent;
  }
}
