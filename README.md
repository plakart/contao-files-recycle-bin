# Contao Files Recycle Bin

**English** | [Deutsch](README.de.md)

Recycle bin for the Contao file manager (Contao 5.7 and 6). Deleted files and folders in `files/` are no longer gone for good: they can be restored in the core module **System → Restore**. They keep their original UUID and all metadata (alt text, important part …), so references in content elements work again.

## Installation

```bash
composer require plakart/contao-files-recycle-bin
```

The recycle bin is enabled after the installation.

## Settings

In **System → Settings → Recycle bin for files**:

- **Enable the recycle bin for files** (default: on). When disabled, Contao deletes permanently again; whatever is already in the recycle bin can still be restored until the retention period expires.
- **Recycle bin size limit (MB)** (default: 0 = no limit). Larger files and folders are deleted permanently, with a notice in the back end.
- **Retention period (days)** (default: 30, like the Contao "Storage time for undo steps"). After that, entries are removed from the recycle bin and from "Restore". It cannot be longer than the storage time for undo steps, because Contao removes the `tl_undo` records itself then. 0 = only that storage time applies.
- **Used disk space** with an **Empty recycle bin** button (administrators only; permanently removes the entries of all users).

## How it works

- On delete (including "Delete all"), an `ondelete_callback` of `tl_files` moves the resource to `var/files-recycle-bin/<undo id>/` and creates a `tl_undo` record with all `tl_files` rows. If the move fails, nothing is deleted.
- On restore, the core inserts the rows again; an `onundo_callback` moves the resource back.
  - If the path is taken, it is renamed to `name_restored.ext` (or `_restored_2` …).
  - Missing parent folders are recreated.
  - Public folders get their symlink in `public/` back.
- In the "Restore" list, each entry shows the file type icon of the file manager, and images (JPG, PNG, GIF, WebP, AVIF, SVG) additionally show a small thumbnail. It is stored in the recycle bin on delete and embedded as data URI; none of it ends up publicly in `assets/images`.
- An hourly cron job removes expired entries (together with their `tl_undo` record) and entries whose `tl_undo` record Contao has already removed.

## Permissions

- Editors only see their own entries in "Restore" (core behavior).
- They can only restore if they have access to the file manager, may upload files (file operation "Upload files") and the original path is inside their file mounts. Otherwise the button is disabled.

## Limitations

- Only deletions in the back end file manager are covered. Deleting via FTP, via the PHP APIs (`File`, `Folder`, `VirtualFilesystem`) or by overwriting during an upload is not covered.
- Resources that are not in the DBAFS (e.g. in `.nosync` folders) are deleted permanently as before: without a `tl_files` row there is nothing the restore could be assigned to.
- For deployments (e.g. Deployer), `var/files-recycle-bin` must be a shared directory. The path can be changed with the parameter `plakart_files_recycle_bin.storage_dir`.

## Development

```bash
composer install
composer test
```
