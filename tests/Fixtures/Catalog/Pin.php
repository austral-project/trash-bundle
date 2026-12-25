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
 * Without trash, prevents the deletion of its article (RESTRICT).
 */
#[ORM\Table(name: 'pin')]
#[ORM\Entity(repositoryClass: CatalogRepository::class)]
class Pin extends Element
{
  #[ORM\ManyToOne(targetEntity: Article::class)]
  #[ORM\JoinColumn(name: 'article_id', nullable: true, onDelete: 'RESTRICT')]
  public ?Article $article = null;
}
