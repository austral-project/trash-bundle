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
use Austral\AdminBundle\Event\ListAdminEvent;
use Austral\ListBundle\Column\ValueColumn;

/**
 * Module of the documents, with the rights by object.
 */
final class DocumentAdmin extends Admin
{
  public function configureListMapper(ListAdminEvent $event): void
  {
    $event->getMapper()->add(new ValueColumn('name'));
  }
}
