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

namespace Austral\TrashBundle\Bridge\Admin\Listener;

use Austral\AdminBundle\Event\DeleteAdminEvent;
use Austral\AdminBundle\Event\DeleteMessagesEvent;
use Austral\TrashBundle\Bridge\Admin\TrashModules;
use Austral\TrashBundle\Exception\TrashRefusedException;
use Austral\TrashBundle\Trash\DeletionGuard;
use Austral\TrashBundle\Trash\TrashManager;

/**
 * Austral Delete Listener.
 *
 * The deletions of the modules with the trash (actions delete, truncate and batch): the object goes to the trash instead
 * of being removed (austral.admin.object.delete), and the texts of the confirmations say so
 * (austral.admin.object.delete_messages). An object needed by another one is not deleted, with the reason; for the other
 * modules, whose deletions are real, an object needed by those of the trash (DeletionGuard).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class DeleteListener
{
  /**
   * Status of the deletion, for the listeners of austral.admin.object.delete_after.
   */
  public const string STATUS_TRASHED = 'trashed';

  /**
   * DeleteListener constructor
   *
   * @param TrashManager  $trash
   * @param TrashModules  $modules
   * @param DeletionGuard $guard
   * @param int           $purgeAfterDays austral_trash.purge.after_days
   */
  public function __construct(
    private readonly TrashManager $trash,
    private readonly TrashModules $modules,
    private readonly DeletionGuard $guard,
    private readonly int $purgeAfterDays,
  ) {
  }

  /**
   * onDelete
   *
   * @param DeleteAdminEvent $event
   *
   * @return void
   */
  public function onDelete(DeleteAdminEvent $event): void
  {
    $object = $event->getObject();
    try
    {
      if (!$this->modules->isEnabled($event->getModule()) || !$this->trash->supports($object))
      {
        // Really deleted, by the admin
        $this->guard->prepare($object);

        return;
      }
      $this->trash->trash($object, $event->getModule()->getPath());
    }
    catch (TrashRefusedException $exception)
    {
      $event->refuse($exception->getReason(), $exception->getParameters());

      return;
    }
    $event->replace(self::STATUS_TRASHED);
  }

  /**
   * onDeleteMessages
   *
   * @param DeleteMessagesEvent $event
   *
   * @return void
   */
  public function onDeleteMessages(DeleteMessagesEvent $event): void
  {
    if (!$this->modules->isEnabled($event->getModule()))
    {
      return;
    }
    // Without automatic purge, the texts do not give the number of days
    $suffix = $this->purgeAfterDays > 0 ? '_days' : '';
    $event
      ->setQuestion('trash.confirm.delete')
      ->setText("trash.confirm.delete_text{$suffix}")
      ->setFlash('trash.flash.deleted')
      ->setTruncateQuestion('trash.confirm.truncate')
      ->setTruncateText("trash.confirm.truncate_text{$suffix}")
      ->setTruncateFlash('trash.flash.truncated')
      ->setBatchQuestion('trash.confirm.batch')
      ->setBatchText("trash.confirm.batch_text{$suffix}")
      ->setBatchFlash('trash.flash.batch')
      ->setParameters(['%days%' => $this->purgeAfterDays]);
  }
}
