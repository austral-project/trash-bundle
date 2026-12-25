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

use Austral\Contracts\Translate\TranslateChildInterface;
use Austral\Contracts\Translate\TranslateMasterInterface;
use Austral\EntityBundle\Entity\Entity;
use Austral\EntityTranslateBundle\Entity\Traits\EntityTranslateChildTrait;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Translation of a product: its link to the product does not prevent its deletion.
 *
 * @extends Entity<Product>
 *
 * @implements TranslateChildInterface<Product>
 */
#[ORM\Table(name: 'product_translate')]
#[ORM\Entity]
class ProductTranslate extends Entity implements TranslateChildInterface
{
  /** @use EntityTranslateChildTrait<Product> */
  use EntityTranslateChildTrait;

  #[ORM\Column(type: Types::STRING, length: 40)]
  #[ORM\Id]
  protected string $id;

  /**
   * @var TranslateMasterInterface<Product>
   */
  #[ORM\ManyToOne(targetEntity: Product::class, inversedBy: 'translates')]
  #[ORM\JoinColumn(name: 'master_id', referencedColumnName: 'id', nullable: false)]
  protected TranslateMasterInterface $master;

  public function __construct(string $id = 'new')
  {
    parent::__construct();
    $this->id = $id;
  }
}
