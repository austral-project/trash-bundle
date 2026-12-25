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
use Doctrine\ORM\Mapping as ORM;

/**
 * Deleted with its article by the cascade "remove" of Doctrine, not by the database.
 */
#[ORM\Table(name: 'comment')]
#[ORM\Entity(repositoryClass: CatalogRepository::class)]
class Comment extends Element implements TrashableInterface
{
  #[ORM\ManyToOne(targetEntity: Article::class, inversedBy: 'comments')]
  #[ORM\JoinColumn(name: 'article_id', nullable: false)]
  public Article $article;
}
