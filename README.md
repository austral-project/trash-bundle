# Austral Trash Bundle

[![Version](https://img.shields.io/packagist/v/austral/trash-bundle?label=version)](https://packagist.org/packages/austral/trash-bundle)
[![CI](https://github.com/austral-project/trash-bundle/actions/workflows/ci.yml/badge.svg?branch=4.x)](https://github.com/austral-project/trash-bundle/actions/workflows/ci.yml)
[![PHP](https://img.shields.io/packagist/dependency-v/austral/trash-bundle/php?version=4.x-dev)](https://packagist.org/packages/austral/trash-bundle)
[![Symfony](https://img.shields.io/badge/symfony-7.4-black)](https://symfony.com/releases/7.4)
[![License](https://img.shields.io/github/license/austral-project/trash-bundle)](LICENSE)

A trash for the entities: a deleted object is hidden from the site and from the admin, then restored with its links or deleted permanently. The back office shows who deleted it and when.

> This bundle is part of [Austral](https://github.com/austral-project), a modular back office and CMS for Symfony.

## Requirements

- PHP 8.4 or higher
- Symfony 7.4
- Doctrine ORM 3

## Installation

```bash
composer require austral/trash-bundle
```

If you do not use Symfony Flex, register the bundle in `config/bundles.php`:

```php
return [
    // ...
    Austral\TrashBundle\AustralTrashBundle::class => ['all' => true],
];
```

Create the entity of the application from the skeleton `src/Skeleton/Entity/TrashItem.php` (`App\Entity\Austral\TrashBundle\TrashItem`, table `austral_trash_item`), then update the database schema:

```bash
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
```

> **Run the migration before the new code is online.** Every query on an entity with a trash reads the table `austral_trash_item`, on the site too. Without this table, these queries fail.

The bundle adds its Doctrine filter itself.

### Choose the entities

Nothing goes to the trash until an entity implements `TrashableInterface`. It has no method and adds no column:

```php
use Austral\Contracts\Trash\TrashableInterface;

class Article extends Entity implements TrashableInterface
{
    // ...
}
```

Add it also to the entities deleted with this one (`onDelete: 'CASCADE'`, `cascade: ['remove']`): see [Linked objects](#linked-objects).

The entity must be in the default entity manager and have one identifier: a string, a GUID or an integer. An entity with a composite or a binary identifier (type `uuid` of Symfony) never goes to the trash: it is really deleted, without a warning.

## Configuration

All the keys are optional:

```yaml
# config/packages/austral_trash.yaml
austral_trash:
  enabled: true              # false: the deletions are permanent again (see Disable the trash)
  modules:                   # modules of the admin with the trash, by path, their children too
    include: []              # e.g. [website/pages]; empty: every module whose entity implements TrashableInterface
    exclude: []              # e.g. [blog/tags]
  purge:
    after_days: 30           # austral:trash:purge deletes the objects in the trash for more than 30 days; 0: never
  entities:
    item: App\Entity\Austral\TrashBundle\TrashItem
```

The name of the table and of its columns are fixed: an application can add columns to its entity, not rename these.

## Usage

### What happens to a deleted object

The object does not change in its table. An item is added to the trash: the object, its label, its module, the date, the id and the name of the user. A Doctrine filter (`austral_trash`) then hides the object from every query: DQL, `find()`, collections and joins, on the site as in the admin. The queries on the other entities do not change.

In the admin, the actions delete, delete all and batch delete use the trash. The confirmation says that the element goes to the trash, and for how many days.

Only the admin does it by itself. In your code, `$entityManager->remove()` is still a permanent deletion: use the `TrashManager`.

### Linked objects

The trash does what a real deletion would do, from the Doctrine mapping:

| Link to the deleted object | Effect |
|---|---|
| `onDelete: 'CASCADE'` or `cascade: ['remove']`, entity with a trash | goes to the trash with it, restored and deleted permanently with it |
| `onDelete: 'CASCADE'` or `cascade: ['remove']`, entity without trash | does not change until the permanent deletion, which deletes it |
| nullable, `onDelete: 'SET NULL'` | set to null, given back by the restoration if it is still null |
| any other reference of a visible entity | the deletion is refused, the message gives the entities that use the object |

The translations of an object follow it. The collections (ManyToMany) lose the object, and find it again when it is restored.

An object that needs another one still in the trash cannot be restored first: the message gives the object to restore.

### Purge

```bash
php bin/console austral:trash:purge                  # every day, by cron or Symfony Scheduler
php bin/console austral:trash:purge --dry-run        # counts, deletes nothing
php bin/console austral:trash:purge --days=7
```

```cron
0 3 * * * php /path/to/project/bin/console austral:trash:purge
```

The purge deletes permanently the objects in the trash for more than `purge.after_days` days, the oldest first. An object that cannot be deleted stays in the trash and is listed; the others are deleted, and the exit code is 1. `after_days: 0` disables the purge without `--days`. Without this command, nothing is deleted automatically.

### Use the trash in your code

`Austral\TrashBundle\Trash\TrashManager` (`austral.trash.manager`):

```php
$item = $trash->trash($article, 'website/articles');   // saves; the module is optional
$trash->restore($item);                                // the object restored, with those of its group
$trash->purge($item);                                  // deletes permanently
```

| Method | |
|---|---|
| `supports($objectOrClass)` | the entity can go to the trash |
| `trash($object, $module)` | puts the object in the trash, with those deleted with it |
| `restore($item)` | restores the object and its links |
| `purge($item)` | deletes permanently the object and its group |
| `getItem($object)`, `isTrashed($object)` | the item of an object |
| `getObject($item)` | the object of an item, hidden from the other queries |

`trash()`, `restore()` and `purge()` throw a `TrashRefusedException` when they are refused: `getReason()` is a translation key (domain `austral`), with `getParameters()`. Each one saves the entity manager by itself.

Give the path of a module to `trash()`: without it, only a root user sees the item in the back office.

A real deletion in your code does not see the objects of the trash that use the object: the database refuses it, or deletes them too. Call the guard before. The admin already does it:

```php
$guard->prepare($category);            // austral.trash.deletion_guard, throws TrashRefusedException
$entityManager->remove($category);
$entityManager->flush();
```

### Events

`TrashEvents`, each one with a `TrashEvent` (`$item`, `$object`, `isRoot()`), dispatched for the object and for each one of its group:

| Event | When |
|---|---|
| `austral.trash.trashing` | before the save: keep your data in the item with `$event->item->setData('name', [...])` |
| `austral.trash.trashed` | the object is in the trash |
| `austral.trash.restoring` | before the save of the restoration: read your data with `getData('name')` |
| `austral.trash.restored` | the object is restored |
| `austral.trash.purged` | the object is permanently deleted (`$object` is null when it was already gone) |

`isRoot()` is true for the object deleted by the user, false for those that follow it.

### Other Austral bundles

Each bridge is loaded when its bundle is enabled, nothing to configure:

| Bundle | Effect |
|---|---|
| seo-bundle | the published URLs of the object are unpublished: it leaves the links and the sitemap. They are published again by the restoration, except those whose status changed in the meantime |
| cache-bundle | the renders and the results of the object are invalidated |
| elastic-search-bundle | the object leaves the search index, and comes back with the restoration |

### Disable the trash

With `enabled: false`, or for a module that is not in `modules`, the deletions of the admin are permanent again. The objects already in the trash **stay hidden**: restore them or delete them permanently from the module Trash, which still works. The configuration page of the admin shows a warning when there are some.

A permanent deletion is refused when an object of the trash needs the object: restore or purge this one first.

**Before you remove the bundle**, empty the trash: without its filter, all the objects of the trash are visible again on the site.

## Administration

With [austral/admin-bundle](https://github.com/austral-project/admin-bundle), the module **Trash** (`trash`) is added to the back office (`src/Bridge/Admin/`):

- the list of the deleted objects, the last one first: item, module, deleted by, date; filters on the module and the date, search in the name and the user;
- restore an object, or delete it permanently, one by one or for a selection (POST with the CSRF token of the admin);
- empty the trash;
- the checks of the configuration page: trash enabled, filter, table, paths of `modules`, number of objects.

An object that followed another one is not in the list: it is restored and deleted with this one.

| Action | Role |
|---|---|
| list | `ROLE_TRASH` |
| restore | `ROLE_TRASH_RESTORE` |
| delete permanently | `ROLE_TRASH_DELETE` |
| empty the trash | `ROLE_TRASH_TRUNCATE` |

`php bin/console austral:admin:roles` creates these roles. They are not enough: a user sees only the objects of the modules that he can list and where he can delete. The restrictions of the module (`configureQuery()`) and the rights by object apply. "Empty the trash" deletes only what he sees. The items without module, or of a module that no longer exists, are for a root user.

The module is changed or disabled in the configuration of admin-bundle:

```yaml
austral_admin:
  modules:
    trash: { enabled: false }
```

## Limits

- **Unique values**: an object in the trash keeps them (a key, the path of a URL). Another object cannot take them until the permanent deletion. `UniqueEntity` does not see the object of the trash: the database gives the error.
- **Files**: the files of an object in the trash are still served at their public URL. The permanent deletion deletes them.
- **SQL written by hand** is not filtered: add your own condition on `austral_trash_item`. A result kept in a cache of your own is not either.
- **Translations**: a query on the entity of the translations alone finds those of the objects in the trash. Join its `master`.
- **Same request**: `find()` can still give an object just put in the trash, from the memory of the entity manager, until `clear()`.
- **Cascade**: the objects that follow another one go to the trash without any check of the rights of the user on them, nor of `modules`.
- **Entity without trash deleted in cascade**: it stays visible while its parent is in the trash, and its link leads to an object that Doctrine cannot load. Implement `TrashableInterface` on it too.
- **`SET NULL`**: every entity that references the object is loaded to be changed. A tag used by thousands of entities takes time and memory.

## Documentation

The full documentation is available at https://austral.dev.

## Versions

| Bundle | Symfony | PHP | Branch |
|--------|---------|-----|---------|
| 4.x    | 7.4     | ≥ 8.4 | `4.x` |

New bundle in Austral 4.0, there is no 3.x version. See the [CHANGELOG](CHANGELOG.md) and [UPGRADE-4.0](UPGRADE-4.0.md).

## Contributing

Contributions are welcome: see the [contributing guide](https://github.com/austral-project/.github/blob/master/CONTRIBUTING.md). To report a security issue, follow the [security policy](https://github.com/austral-project/.github/blob/master/SECURITY.md).

## License

MIT, see [LICENSE](LICENSE).

## Credits

Created by [Matthieu Beurel](https://www.mbeurel.com). Sponsored by [Yipikai Studio](https://yipikai.studio).

Austral V4 is designed and maintained by Matthieu Beurel. Parts of the code, tests and documentation were written with the assistance of Claude (Anthropic); every change is reviewed by the maintainer.
