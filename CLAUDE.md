# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project

- Package: `plakart/contao-files-recycle-bin`, PHP namespace `Plakart\ContaoFilesRecycleBinBundle`
- Purpose: recycle bin for the Contao file manager; deleted files/folders are restored via the core "Restore" module (`tl_undo`)
- Targets: Contao `^5.7 || ^6.0`, PHP `^8.3`
- Local test installations (DDEV): `~/projects/contao57` and `~/projects/contao6`, both link this bundle via a path repository

## Decisions that are easy to break

- **No own DC driver.** The bundle hooks into `DC_Folder::delete()` via the `ondelete_callback` of `tl_files` (priority -1024, runs last) and moves the resource away. The core then deletes nothing (`Files::delete()` on a missing path is a no-op), syncs the DBAFS and logs as usual. Moving must never fall back to a permanent deletion: on failure the listener redirects with an error.
- **Undo data layout:** one `tl_undo` record per deleted resource, `data = ['tl_files' => rows]`, **root row at index 0** (the core undo label and `UndoOperationListener` read `[$table][0]`).
- **Restore order:** `DC_Table::undo()` inserts the rows in order inside a transaction and calls the `onundo_callback` after each row. The resource is moved back after the *last* row (row count from `meta.json`), so a failing insert never leaves a moved resource behind. Path renames (`_restored`) are applied row by row.
- **Storage:** `<storage_dir>/<undo id>/meta.json` + `data/<name>`. The hourly cron (`RecycleBin::purge()`) removes entries older than `filesRecycleBinPeriod` (days, from `meta.json` `deletedAt`) *together with their `tl_undo` record* (tl_undo first, so no undo record points to a missing resource), and orphans: numeric folders older than one hour without a `tl_undo` record (the record may not be committed yet).
- **Settings legend `files_recycle_bin_legend`** (after `files_legend`). `filesRecycleBinUsage` is display only (`input_field_callback`). Its "empty" button submits the settings form via `formaction` to `EmptyRecycleBinController` (POST), so the form's request token is checked by the core `RequestTokenListener`; `formnovalidate` skips the settings validation, the settings themselves are not saved. Redirect with 303 for Turbo.
- **Emptying the bin** needs `RecycleBinPermissions::FIELD`/`EMPTY` (`contao_user.filesRecycleBinPermissions`, checked by the core `BackendAccessVoter`, admins always pass). The field exists in `tl_user`/`tl_user_group` and is listed in `$GLOBALS['TL_PERMISSIONS']`, so group values are merged. Second entry point: the global operation `filesRecycleBinEmpty` in `tl_undo`; generic global operations are GET links, so its `button_callback` renders its own POST form with `REQUEST_TOKEN` (like the core `operations.html.twig`). The controller redirects to the module in the POST field `return` (whitelist).
- **Permissions:** `DC_Table::undo()` checks nothing itself, so `RecycleBin::restoreRow()` checks the same `CreateAction` as the undo button. `RestoreFilesVoter` (priority 50: after `TableAccessVoter` 100, before `DefaultDataContainerVoter` -1024; Contao uses the priority strategy in the back end) adds fop `f1` + file mounts. It only acts on CreateActions with a `uuid`, which DC_Folder never passes.
- **`LoadFilesDcaListener`** loads the `tl_files` DCA with `tl_undo`: the core `TableAccessVoter` denies non-admins if the DCA of the table is not loaded, which disabled the undo button in the list.
- **Preview in the "Restore" list:** `UndoLabelListener` decorates the core service `contao.listener.data_container.undo.label` and swaps `$row['preview']` for tl_files entries with HTML rendered at display time (`Preview::render()`: file manager icon via `Image::getHtml()`, current icon paths and the viewer's language). The core listener returns a string in 5.7 and a `RecordLabel` in 6, pass it through unchanged. The stored `tl_undo.preview` is only a text fallback. Thumbnails (`thumbnail.jpg|png|svg` next to `meta.json`, created at 2x of 100x75) are embedded as data URI; the HTML must survive the back end HTML sanitizer (`allowedTags`/`allowedAttributes`), and the back end CSS sets `img { height:auto }`, hence the inline width/height styles. Creating a thumbnail must never throw.
- **Defaults** live in `contao/config/config.php`; Contao includes `localconfig.php` again after all `config.php` files, so saved settings win.

## Conventions

- English everywhere in code: identifiers, docblocks, comments, commit messages. Back end labels in German and English.
- Tests: PHPUnit with `contao/test-case`, run in the DDEV container: `ddev exec -d /var/www/contao-extensions/contao-files-recycle-bin vendor/bin/phpunit` (from one of the test installations). Check both core versions: `composer update --with contao/core-bundle:5.7.* --with contao/test-case:5.7.*`.
- Use stubs (`createStub`) unless a test sets expectations, PHPUnit 12 reports mocks without expectations.
