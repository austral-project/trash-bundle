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

namespace Austral\TrashBundle\Tests\Fixtures\Admin;

use Austral\AdminBundle\Admin\Admin;
use Austral\AdminBundle\Event\FormAdminEvent;
use Austral\AdminBundle\Event\ListAdminEvent;
use Austral\FormBundle\Field\TextField;
use Austral\ListBundle\Column\ValueColumn;

/**
 * Module of the articles.
 */
final class ArticleAdmin extends Admin
{
  public function configureListMapper(ListAdminEvent $event): void
  {
    $event->getMapper()->add(new ValueColumn('name'));
  }

  public function configureFormMapper(FormAdminEvent $event): void
  {
    $event->getMapper()->addFieldset('general')->add(TextField::create('name'));
  }
}
