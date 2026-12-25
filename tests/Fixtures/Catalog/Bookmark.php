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
 * As a pin, but it can go to the trash too.
 */
#[ORM\Table(name: 'bookmark')]
#[ORM\Entity(repositoryClass: CatalogRepository::class)]
class Bookmark extends Element implements TrashableInterface
{
  #[ORM\ManyToOne(targetEntity: Article::class)]
  #[ORM\JoinColumn(name: 'article_id', nullable: false, onDelete: 'RESTRICT')]
  public Article $article;
}
