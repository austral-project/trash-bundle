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

use Doctrine\ORM\Mapping as ORM;

/**
 * Without trash, deleted with its article by the database.
 */
#[ORM\Table(name: 'note')]
#[ORM\Entity(repositoryClass: CatalogRepository::class)]
class Note extends Element
{
  #[ORM\ManyToOne(targetEntity: Article::class)]
  #[ORM\JoinColumn(name: 'article_id', nullable: false, onDelete: 'CASCADE')]
  public Article $article;
}
