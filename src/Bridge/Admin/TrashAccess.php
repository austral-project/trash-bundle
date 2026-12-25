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

use Austral\AdminBundle\Event\QueryAdminEvent;
use Austral\AdminBundle\Module\Module;
use Austral\AdminBundle\Module\ModuleAction;
use Austral\AdminBundle\Module\ModuleFactory;
use Austral\AdminBundle\Page\EntityQuery;
use Austral\TrashBundle\Entity\Interfaces\TrashItemInterface;
use Austral\TrashBundle\EntityManager\TrashItemEntityManager;
use Austral\TrashBundle\Query\SubqueryMerger;
use Austral\TrashBundle\Query\TrashIdFunction;
use Austral\TrashBundle\Query\TrashInFunction;
use Austral\TrashBundle\Trash\TrashManager;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * Austral Trash Access.
 *
 * The items of the trash that a user sees, restores and deletes: those of the modules that he can list and where he can
 * delete, and in these modules the objects that he would see out of the trash. An item without module (deleted by a command)
 * or of a module removed from the configuration is for a root user only.
 *
 * All is done by the query of the items: a condition by module, with the query of the module itself as subquery when it is
 * restricted (Admin::configureQuery(), listeners, rights by object). This subquery sees the objects in the trash
 * (AUSTRAL_TRASH_IN). The objects are loaded only for the rules of the rights by object, asked for each item, in one query
 * for the items of the page.
 *
 * The rights of the module of the trash itself (ROLE_TRASH...) are checked by the admin.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class TrashAccess
{
  /**
   * Role that sees the whole trash.
   */
  public const string ROLE_ROOT = 'ROLE_ROOT';

  /**
   * Prefix of the names added to the queries.
   */
  private const string PREFIX = 'austral_trash';

  /**
   * TrashAccess constructor
   *
   * @param AuthorizationCheckerInterface $authorizationChecker
   * @param ModuleFactory                 $modules
   * @param EntityQuery                   $query
   * @param TrashItemEntityManager        $items
   * @param TrashManager                  $trash
   * @param SubqueryMerger                $merger
   */
  public function __construct(
    private readonly AuthorizationCheckerInterface $authorizationChecker,
    private readonly ModuleFactory $modules,
    private readonly EntityQuery $query,
    private readonly TrashItemEntityManager $items,
    private readonly TrashManager $trash,
    private readonly SubqueryMerger $merger,
  ) {
  }

  /**
   * isRoot
   *
   * @return bool
   */
  public function isRoot(): bool
  {
    return $this->authorizationChecker->isGranted(self::ROLE_ROOT);
  }

  /**
   * restrict
   * Restricts a query of items to those of the user.
   *
   * @param QueryBuilder $queryBuilder
   * @param string       $alias        alias of the items
   * @param Request      $request
   *
   * @return void
   */
  public function restrict(QueryBuilder $queryBuilder, string $alias, Request $request): void
  {
    if ($this->isRoot())
    {
      return;
    }
    $conditions = [];
    foreach ($this->modules() as $index => $module)
    {
      $prefix = self::PREFIX."_{$index}";
      $condition = "{$alias}.module = :{$prefix}_path AND {$alias}.objectClass = :{$prefix}_class";
      $queryBuilder
        ->setParameter("{$prefix}_path", $module->getPath())
        ->setParameter("{$prefix}_class", $this->objectClass($module));
      $objects = $this->query->queryBuilder($module, $request, QueryAdminEvent::CONTEXT_OBJECT)->resetDQLPart('orderBy');
      if ($this->isRestricted($objects))
      {
        $objects->select(\sprintf('%s(%s.%s)', TrashIdFunction::NAME, EntityQuery::ROOT_ALIAS, $this->query->identifier($module)));
        $condition .= \sprintf(' AND %s(%s.objectId, %s) = 1', TrashInFunction::NAME, $alias, $this->merger->merge($queryBuilder, $objects, "{$prefix}_objects"));
      }
      $conditions[] = "({$condition})";
    }
    $queryBuilder->andWhere([] === $conditions ? '1 = 0' : implode(' OR ', $conditions));
  }

  /**
   * modules
   * The modules with objects in the trash where the user can list and delete.
   *
   * @return list<Module>
   */
  public function modules(): array
  {
    $modules = [];
    foreach ($this->items->getRepository()?->selectModules() ?? [] as $path)
    {
      if (null !== ($module = $this->module($path)) && $module->isGranted(ModuleAction::DELETE))
      {
        $modules[] = $module;
      }
    }

    return $modules;
  }

  /**
   * module
   * The module of a path, null when it is not a module of entities of the configuration any more.
   *
   * @param string|null $path
   *
   * @return Module|null
   */
  public function module(?string $path): ?Module
  {
    $registry = $this->modules->getRegistry();

    return null !== $path && $registry->has($path) && $registry->get($path)->isEntity() ? $this->modules->create($path) : null;
  }

  /**
   * isGranted
   * The user can restore or delete the object of an item.
   *
   * @param TrashItemInterface $item
   * @param Request            $request
   *
   * @return bool
   *
   * @throws \LogicException when the entity of the items has no repository
   */
  public function isGranted(TrashItemInterface $item, Request $request): bool
  {
    if ($this->isRoot())
    {
      return true;
    }
    $queryBuilder = $this->items->createQueryBuilder()
      ?? throw new \LogicException('The entity of the items of the trash has no repository.');
    $queryBuilder->select('COUNT(root.id)')->andWhere('root.id = :id')->setParameter('id', $item->getId());
    $this->restrict($queryBuilder, 'root', $request);

    return (int) $queryBuilder->getQuery()->getSingleScalarResult() > 0 && $this->isObjectGranted($item);
  }

  /**
   * isObjectGranted
   * The right to delete the object, for an item given by restrict(): only the rights by object can still refuse it. The
   * objects of the items already loaded (the page of the list) are loaded together.
   *
   * @param TrashItemInterface $item
   *
   * @return bool
   */
  public function isObjectGranted(TrashItemInterface $item): bool
  {
    if ($this->isRoot())
    {
      return true;
    }
    $module = $this->module($item->getModule());
    if (null === $module)
    {
      return false;
    }
    if (!$module->getDefinition()->isObjectRightsEnabled())
    {
      return true;
    }
    $loaded = $this->items->getDoctrineEntityManager()->getUnitOfWork()->getIdentityMap()[$this->items->getClassMetadata()?->rootEntityName] ?? [];
    $this->trash->preload(array_values(array_filter(
      $loaded,
      static fn (object $other): bool => $other instanceof TrashItemInterface && null === $other->getParentItem() && $other->getModule() === $item->getModule(),
    )));
    $object = $this->trash->getObject($item);

    return null !== $object && $module->isGranted(ModuleAction::DELETE, $object);
  }

  /**
   * isRestricted
   * The query of a module does not give all its entities.
   *
   * @param QueryBuilder $queryBuilder
   *
   * @return bool
   */
  private function isRestricted(QueryBuilder $queryBuilder): bool
  {
    return null !== $queryBuilder->getDQLPart('where') || null !== $queryBuilder->getDQLPart('having') || [] !== $queryBuilder->getDQLPart('join');
  }

  /**
   * objectClass
   *
   * @param Module $module
   *
   * @return class-string
   *
   * @throws \LogicException when the entity manager of the module has no entity class
   */
  private function objectClass(Module $module): string
  {
    $metadata = $module->getEntityManager()->getClassMetadata()
      ?? throw new \LogicException(\sprintf('The entity manager of the admin module "%s" has no entity class.', $module->getPath()));

    return $metadata->rootEntityName;
  }
}
