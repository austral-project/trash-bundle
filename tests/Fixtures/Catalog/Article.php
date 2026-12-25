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
 * An article: its children, its comments and its notes depend on it.
 */
#[ORM\Table(name: 'article')]
#[ORM\Entity(repositoryClass: CatalogRepository::class)]
class Article extends Element implements TrashableInterface
{
  #[ORM\ManyToOne(targetEntity: Category::class, inversedBy: 'articles')]
  #[ORM\JoinColumn(name: 'category_id', nullable: true, onDelete: 'SET NULL')]
  public ?Category $category = null;

  #[ORM\ManyToOne(targetEntity: self::class)]
  #[ORM\JoinColumn(name: 'parent_id', nullable: true, onDelete: 'CASCADE')]
  public ?Article $parent = null;

  /**
   * @var Collection<int, Tag>
   */
  #[ORM\JoinTable(name: 'article_tag')]
  #[ORM\ManyToMany(targetEntity: Tag::class)]
  public Collection $tags;

  /**
   * @var Collection<int, Comment>
   */
  #[ORM\OneToMany(targetEntity: Comment::class, mappedBy: 'article', cascade: ['remove'])]
  public Collection $comments;

  public function __construct(string $id = 'new', ?string $name = null)
  {
    parent::__construct($id, $name);
    $this->tags = new ArrayCollection();
    $this->comments = new ArrayCollection();
  }
}
