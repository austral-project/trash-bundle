# Upgrade to 4.0

`austral/trash-bundle` is new in Austral 4.0: there is no 3.x version to upgrade from.

## Requirements

- PHP 8.4 minimum
- Symfony 7.4
- Doctrine ORM 3
- `austral/contracts` 4.0, with `TrashableInterface`; for the back office, `austral/admin-bundle` 4.0, with `AdminEvents::DELETE`

## Installation in an application upgraded from Austral 3.1

```diff
+ "austral/trash-bundle": "^4.0"
```

1. Register the bundle in `config/bundles.php` if you do not use Symfony Flex.
2. Create the entity `App\Entity\Austral\TrashBundle\TrashItem` from the skeleton of `src/Skeleton/Entity/`.
3. Create the table: `doctrine:migrations:diff`, then `doctrine:migrations:migrate`. **On a server, run the migration before the new code is online**: the queries on the entities with a trash read this table.
4. Implement `Austral\Contracts\Trash\TrashableInterface` in the entities that must go to the trash, and in those deleted with them.
5. Give the roles `ROLE_TRASH`, `ROLE_TRASH_RESTORE`, `ROLE_TRASH_DELETE` and `ROLE_TRASH_TRUNCATE` to the groups (`austral:admin:roles` creates them).
6. Run `austral:trash:purge` every day.

## What changes in the application

- The queries written in SQL still see the objects of the trash: add a condition on `austral_trash_item`.
- `$entityManager->remove()` is still a permanent deletion. Use `austral.trash.manager` to put an object in the trash from your code.
- A listener of `AdminEvents::DELETE_AFTER` also receives the objects put in the trash: `$event->getDeletion()` is `trashed` instead of `deleted`.
