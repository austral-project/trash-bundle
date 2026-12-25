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
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

/**
 * Its articles lose it when it goes to the trash (SET NULL).
 */
#[ORM\Table(name: 'category')]
#[ORM\Entity(repositoryClass: CatalogRepository::class)]
class Category extends Element implements TrashableInterface
{
  /**
   * @var Collection<int, Article>
   */
  #[ORM\OneToMany(targetEntity: Article::class, mappedBy: 'category')]
  public Collection $articles;

  public function __construct(string $id = 'new', ?string $name = null)
  {
    parent::__construct($id, $name);
    $this->articles = new ArrayCollection();
  }
}
