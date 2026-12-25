# Changelog

All notable changes to this bundle are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html). All Austral bundles share the same major and minor version.

## [Unreleased]

First version of `austral/trash-bundle`: a trash for the entities, restored with their links or deleted permanently.

### Added

- The entities implementing `Austral\Contracts\Trash\TrashableInterface` go to the trash instead of being deleted: no column is added to them, an item is added to the table `austral_trash_item`.
- `TrashItem` entity (mapped superclass), its interface, its repository, its entity manager (`austral.entity_manager.trash_item`) and the skeleton `App\Entity\Austral\TrashBundle\TrashItem`: object, module, label, date, id and name of the user, group, links to give back, data of the bridges.
- `Filter\TrashFilter`: Doctrine filter `austral_trash`, always enabled, added to the default entity manager by the extension; `Filter\FilterScope` reads the objects of the trash.
- `Trash\TrashManager` (`austral.trash.manager`): `trash()`, `restore()`, `purge()`, `getItem()`, `isTrashed()`, `getObject()`; `Exception\TrashRefusedException`.
- `Trash\ReferenceInspector`: the dependents of an object (cascade) follow it when they have a trash, the references `SET NULL` are set to null and given back, the other references refuse the deletion.
- `Trash\DeletionGuard` (`austral.trash.deletion_guard`): refuses a permanent deletion when objects of the trash need the object; used by the deletions of the admin that do not go to the trash.
- Events `TrashEvents::TRASHING`, `TRASHED`, `RESTORING`, `RESTORED` and `PURGED` (`TrashEvent`).
- `austral:trash:purge` command and `Purge\TrashPurger` (`austral.trash.purger`): permanent deletion of the objects in the trash for more than `austral_trash.purge.after_days` days; `--days`, `--dry-run`.
- Bridge with admin-bundle: the deletions of the modules go to the trash (`DeleteListener`, status `trashed`), with their own texts of confirmation; module `trash` (list, filters, restore, permanent deletion, batch actions, empty the trash), restricted to the modules and the objects of the user; checks of the configuration page.
- Bridge with seo-bundle: the URLs of an object are unpublished in the trash, published again by the restoration.
- Bridge with cache-bundle: the renders and the results of an object are invalidated.
- Bridge with elastic-search-bundle: an object in the trash is not in the index.
- Configuration `austral_trash`: `enabled`, `modules` (`include`, `exclude`), `purge.after_days`, `entities.item`.
- Translations `austral.en.yaml` / `austral.fr.yaml`.
- Tests on SQLite: configuration, container, filter, references, manager, purge, bridges and module of the admin.
