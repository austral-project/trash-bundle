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

namespace Austral\TrashBundle\Bridge\Admin;

use Austral\AdminBundle\Admin\Admin;
use Austral\AdminBundle\Event\AdminEvents;
use Austral\AdminBundle\Event\BatchAdminEvent;
use Austral\AdminBundle\Event\DeleteAdminEvent;
use Austral\AdminBundle\Event\DeleteMessagesEvent;
use Austral\AdminBundle\Event\FilterAdminEvent;
use Austral\AdminBundle\Event\ListAdminEvent;
use Austral\AdminBundle\Event\PageAdminEvent;
use Austral\AdminBundle\Event\QueryAdminEvent;
use Austral\AdminBundle\Module\Module;
use Austral\AdminBundle\Module\ModuleAction;
use Austral\AdminBundle\Module\ModuleRegistry;
use Austral\AdminBundle\Page\ActionResponder;
use Austral\AdminBundle\Page\BatchAction;
use Austral\AdminBundle\Routing\AdminUrlGenerator;
use Austral\Contracts\Action\Action;
use Austral\FilterBundle\Filter\ChoiceFilter;
use Austral\FilterBundle\Filter\PeriodFilter;
use Austral\FilterBundle\Filter\SearchFilter;
use Austral\ListBundle\Column\DateColumn;
use Austral\ListBundle\Column\ValueColumn;
use Austral\TrashBundle\Entity\Interfaces\TrashItemInterface;
use Austral\TrashBundle\EntityManager\TrashItemEntityManager;
use Austral\TrashBundle\Exception\TrashRefusedException;
use Austral\TrashBundle\Trash\TrashManager;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * Austral Trash Admin.
 *
 * Module trash of admin-bundle: the objects deleted in the modules with the trash, with the user and the date (filters
 * on the module and the date, search in the name and the user). They are restored (extra action "restore": POST + CSRF)
 * or deleted permanently (actions delete, truncate and batch of the admin, done by the TrashManager). An object put in
 * the trash with another one is not in the list: it follows this one.
 *
 * A user sees and changes only the items of TrashAccess, in every query and again in each action.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class TrashAdmin extends Admin
{
  public const string ACTION_RESTORE = 'restore';

  /**
   * Status of a permanent deletion, for the listeners of AdminEvents::DELETE_AFTER.
   */
  public const string STATUS_PURGED = 'purged';

  /**
   * TrashAdmin constructor
   *
   * @param TrashManager           $trash
   * @param TrashAccess            $access
   * @param TrashItemEntityManager $items
   * @param ModuleRegistry         $registry
   * @param AdminUrlGenerator      $urls
   * @param ActionResponder        $responder
   */
  public function __construct(
    private readonly TrashManager $trash,
    private readonly TrashAccess $access,
    private readonly TrashItemEntityManager $items,
    private readonly ModuleRegistry $registry,
    private readonly AdminUrlGenerator $urls,
    private readonly ActionResponder $responder,
  ) {
  }

  /**
   * {@inheritDoc}
   */
  public function getEvents(): array
  {
    return [
      AdminEvents::DELETE => 'purge',
      AdminEvents::DELETE_MESSAGES => 'configureDeleteMessages',
    ];
  }

  /**
   * {@inheritDoc}
   */
  public function configureQuery(QueryAdminEvent $event): void
  {
    $builder = $event->getQueryBuilder();
    $root = $event->getRootAlias();
    $builder->andWhere("{$root}.parentItem IS NULL");
    $this->access->restrict($builder, $root, $event->getRequest());
    if ($event->is(QueryAdminEvent::CONTEXT_LIST))
    {
      $builder->orderBy("{$root}.deletedAt", 'DESC');
    }
  }

  /**
   * {@inheritDoc}
   */
  public function configureListMapper(ListAdminEvent $event): void
  {
    $module = $event->getModule();
    $urls = $this->urls;
    $mapper = $event->getMapper();
    $mapper
      ->add(new ValueColumn('label', ['label' => 'trash.fields.label', 'size' => 'col--wrap']))
      ->add(new ValueColumn('module', [
        'label' => 'trash.fields.module',
        'getter' => fn (TrashItemInterface $item): string => $this->moduleLabel($item),
        'translate_value' => true,
      ]))
      ->add(new ValueColumn('deletedByName', ['label' => 'trash.fields.deletedBy']))
      ->add(new DateColumn('deletedAt', ['label' => 'trash.fields.deletedAt', 'date_format' => 'Y-m-d H:i']));

    $mapper->removeRowAction(self::ACTION_RESTORE);
    if ($module->isGranted(self::ACTION_RESTORE))
    {
      $mapper->addRowAction(new Action(self::ACTION_RESTORE, [
        'label' => 'trash.actions.restore',
        'picto' => 'austral-picto/rotate-anticlockwise',
        'url' => static fn (object $item): string => $urls->object($module, self::ACTION_RESTORE, $item),
        'attr' => ['data-method' => 'post', 'data-confirm' => 'trash.confirm.restore', 'data-confirm-text' => 'trash.confirm.restore_text'],
        'granted' => $this->isGranted(...),
      ]), -10);
      $event->addBatchAction(new BatchAction(self::ACTION_RESTORE, [
        'label' => 'trash.actions.restore',
        'picto' => 'austral-picto/rotate-anticlockwise',
        'confirm' => 'trash.confirm.batch_restore',
        'confirm_text' => 'trash.confirm.batch_restore_text',
        'flash' => 'trash.flash.batch_restored',
        'granted' => $this->isGranted(...),
        'handler' => $this->restoreBatch(...),
      ]));
    }

    // The default actions of the admin, with the words of the trash
    $delete = $this->action($mapper->getRowActions(), ModuleAction::DELETE);
    if (null !== $delete)
    {
      $mapper->addRowAction(new Action(ModuleAction::DELETE, ['label' => 'trash.actions.purge', 'granted' => $this->isGranted(...)] + $delete->getOptions()));
    }
    $truncate = $this->action($mapper->getActions(), ModuleAction::TRUNCATE);
    if (null !== $truncate)
    {
      $mapper->addAction(new Action(ModuleAction::TRUNCATE, ['label' => 'trash.actions.empty'] + $truncate->getOptions()));
    }
    $batchDelete = $event->getBatchActions()[ModuleAction::DELETE] ?? null;
    if (null !== $batchDelete)
    {
      $event->addBatchAction(new BatchAction(ModuleAction::DELETE, ['label' => 'trash.actions.purge'] + $batchDelete->getOptions()));
    }
  }

  /**
   * {@inheritDoc}
   */
  public function configureFilterMapper(FilterAdminEvent $event): void
  {
    $modules = [];
    foreach ($this->access->isRoot() ? $this->items->getRepository()?->selectModules() ?? [] : array_map(static fn (Module $module): string => $module->getPath(), $this->access->modules()) as $path)
    {
      $modules[$this->pathLabel($path)] = $path;
    }
    $event->getMapper()->filter()
      ->add(new SearchFilter('search', ['label' => 'trash.fields.search', 'properties' => ['label', 'deletedByName']]))
      ->add(new ChoiceFilter('module', ['label' => 'trash.fields.module', 'choices' => $modules]))
      ->add(new PeriodFilter('deletedAt', ['label' => 'trash.fields.deletedAt']));
  }

  /**
   * configureDeleteMessages
   * Texts of the permanent deletions.
   *
   * @param DeleteMessagesEvent $event
   *
   * @return void
   */
  public function configureDeleteMessages(DeleteMessagesEvent $event): void
  {
    $event
      ->setQuestion('trash.confirm.purge')
      ->setText('trash.confirm.purge_text')
      ->setFlash('trash.flash.purged')
      ->setTruncateQuestion('trash.confirm.empty')
      ->setTruncateText('trash.confirm.empty_text')
      ->setTruncateFlash('trash.flash.emptied')
      ->setBatchQuestion('trash.confirm.batch_purge')
      ->setBatchText('trash.confirm.batch_purge_text')
      ->setBatchFlash('trash.flash.batch_purged');
  }

  /**
   * restore
   * Restores an object (POST, CSRF checked by the admin), then goes back to the list.
   *
   * @param PageAdminEvent $event
   *
   * @return void
   *
   * @throws MethodNotAllowedHttpException when the request is not a POST
   * @throws AccessDeniedException         when the user cannot delete in the module of the object
   */
  public function restore(PageAdminEvent $event): void
  {
    $module = $event->getModule();
    $request = $event->getRequest();
    if (!$request->isMethod('POST'))
    {
      throw new MethodNotAllowedHttpException(['POST'], 'An object is restored with a POST.');
    }
    $item = $this->item($event->getObject());
    if (!$this->access->isGranted($item, $request))
    {
      throw new AccessDeniedException('This object of the trash cannot be restored by this user.');
    }
    $id = $item->getId();
    try
    {
      $this->trash->restore($item);
    }
    catch (TrashRefusedException $exception)
    {
      $this->responder->flash($request, 'error', $exception->getReason(), $exception->getParameters());
      $event->setResponse($this->responder->respond($module, $request, ['status' => 'refused', 'id' => $id, 'message' => $this->responder->message($exception->getReason(), $exception->getParameters())], Response::HTTP_CONFLICT));

      return;
    }
    $this->responder->flash($request, 'success', 'trash.flash.restored');
    $event->setResponse($this->responder->respond($module, $request, ['status' => 'restored', 'id' => $id]));
  }

  /**
   * purge
   * The deletion of an item is the permanent deletion of its object (AdminEvents::DELETE).
   *
   * @param DeleteAdminEvent $event
   *
   * @return void
   */
  public function purge(DeleteAdminEvent $event): void
  {
    $item = $this->item($event->getObject());
    if (null === $this->items->getDoctrineEntityManager()->find($item::class, $item->getId()))
    {
      // Deleted with another object of the selection
      $event->replace(self::STATUS_PURGED);

      return;
    }
    if (!$this->access->isGranted($item, $event->getRequest()))
    {
      $event->refuse('trash.refused.denied', ['%label%' => $item->getLabel()]);

      return;
    }
    try
    {
      $this->trash->purge($item);
    }
    catch (TrashRefusedException $exception)
    {
      $event->refuse($exception->getReason(), $exception->getParameters());

      return;
    }
    $event->replace(self::STATUS_PURGED);
  }

  /**
   * restoreBatch
   * Restores the objects selected, those that cannot be are left in the trash.
   *
   * @param BatchAdminEvent $event
   *
   * @return void
   */
  private function restoreBatch(BatchAdminEvent $event): void
  {
    foreach ($event->getObjects() as $object)
    {
      try
      {
        $this->trash->restore($this->item($object));
      }
      catch (TrashRefusedException $exception)
      {
        $event->refuse($object, $exception->getReason(), $exception->getParameters());
      }
    }
  }

  /**
   * action
   *
   * @param list<Action> $actions
   * @param string       $name
   *
   * @return Action|null
   */
  private function action(array $actions, string $name): ?Action
  {
    return array_find($actions, static fn (Action $action): bool => $name === $action->getName());
  }

  /**
   * isGranted
   *
   * @param object|array<array-key, mixed>|null $item Null for the button of the batch actions
   *
   * @return bool
   */
  private function isGranted(object|array|null $item = null): bool
  {
    return !$item instanceof TrashItemInterface || $this->access->isObjectGranted($item);
  }

  /**
   * moduleLabel
   * The name of the module of an item, the class of its object without module.
   *
   * @param TrashItemInterface $item
   *
   * @return string
   */
  private function moduleLabel(TrashItemInterface $item): string
  {
    $path = $item->getModule();

    return null !== $path ? $this->pathLabel($path) : substr((string) strrchr("\\{$item->getObjectClass()}", '\\'), 1);
  }

  /**
   * pathLabel
   *
   * @param string $path
   *
   * @return string Translation key, the path when the module is not in the configuration any more
   */
  private function pathLabel(string $path): string
  {
    return $this->registry->has($path) ? "pages.names.{$this->registry->get($path)->getTranslationKey()}.plural" : $path;
  }

  /**
   * item
   *
   * @param object|null $item
   *
   * @return TrashItemInterface
   *
   * @throws \LogicException when the entity of the module is not an item of the trash
   */
  private function item(?object $item): TrashItemInterface
  {
    return $item instanceof TrashItemInterface ? $item : throw new \LogicException('The entity of the module of the trash must implement TrashItemInterface.');
  }
}
