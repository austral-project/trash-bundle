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
use Austral\Contracts\Trash\TrashableInterface;
use Austral\EntityBundle\Entity\Entity;
use Austral\EntityTranslateBundle\Entity\Traits\EntityTranslateMasterTrait;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * A translated entity without URL.
 *
 * @extends Entity<Product>
 *
 * @implements TranslateMasterInterface<Product>
 */
#[ORM\Table(name: 'product')]
#[ORM\Entity]
class Product extends Entity implements TranslateMasterInterface, TrashableInterface
{
  /** @use EntityTranslateMasterTrait<Product> */
  use EntityTranslateMasterTrait;

  #[ORM\Column(type: Types::STRING, length: 40)]
  #[ORM\Id]
  protected string $id;

  /**
   * @var Collection<int, TranslateChildInterface<Product>>
   */
  #[ORM\OneToMany(targetEntity: ProductTranslate::class, mappedBy: 'master', cascade: ['persist', 'remove'])]
  protected Collection $translates;

  public function __construct(string $id = 'new')
  {
    parent::__construct();
    $this->id = $id;
    $this->translates = new ArrayCollection();
  }

  public function getTranslateClassname(): string
  {
    return ProductTranslate::class;
  }

  public function createNewTranslateByLanguage(): TranslateChildInterface
  {
    $language = $this->getLanguageCurrent();
    $translate = new ProductTranslate($this->id.'-'.$language);
    $translate->setMaster($this);
    $translate->setIsReferent(0 === \count($this->getTranslatesByLanguage()));
    $translate->setLanguage($language);
    $this->setTranslateCurrent($translate);

    return $translate;
  }

  /**
   * A new translation in a language.
   */
  public function translate(string $language): self
  {
    $this->setCurrentLanguage($language);
    $this->createNewTranslateByLanguage();

    return $this;
  }
}
