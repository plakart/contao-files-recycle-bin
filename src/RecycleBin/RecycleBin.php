<?php

declare(strict_types=1);

/*
 * This file is part of Contao Files Recycle Bin.
 *
 * (c) plakart GmbH & Co. KG (https://plakart.de)
 * author Jannik Nölke (https://jaynoe.de)
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Plakart\ContaoFilesRecycleBinBundle\RecycleBin;

use Contao\Automator;
use Contao\BackendUser;
use Contao\Config;
use Contao\CoreBundle\Exception\AccessDeniedException;
use Contao\CoreBundle\Filesystem\Dbafs\DbafsManager;
use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\CoreBundle\Security\ContaoCorePermissions;
use Contao\CoreBundle\Security\DataContainer\CreateAction;
use Contao\Message;
use Contao\StringUtil;
use Contao\System;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Filesystem\Path;
use Symfony\Component\Finder\Finder;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Moves deleted resources of the file manager (tl_files) into a recycle bin and
 * restores them via the core "Restore" module (tl_undo).
 *
 * Every deletion gets its own tl_undo record. The tl_files rows of the resource
 * (root first, then all children) are stored as undo data, so DC_Table::undo()
 * re-inserts them with their original UUIDs. The physical resource is stored in
 * "<storage_dir>/<undo id>/data/<name>" together with a meta.json file.
 */
class RecycleBin
{
    public const CONFIG_ENABLED = 'filesRecycleBin';

    public const CONFIG_MAX_SIZE = 'filesRecycleBinMaxSize';

    public const CONFIG_PERIOD = 'filesRecycleBinPeriod';

    private const TABLE = 'tl_files';

    /**
     * Restore state per undo ID for the current request (see restoreRow()).
     *
     * @var array<int, array{meta: array<string, mixed>, target: string, processed: int}>
     */
    private array $restoreState = [];

    private readonly Filesystem $filesystem;

    public function __construct(
        private readonly Connection $connection,
        private readonly ContaoFramework $framework,
        private readonly Security $security,
        private readonly TranslatorInterface $translator,
        private readonly DbafsManager $dbafsManager,
        private readonly Preview $preview,
        private readonly LoggerInterface $logger,
        private readonly string $projectDir,
        private readonly string $storageDir,
        private readonly string $uploadPath,
        private readonly string $webDir,
    ) {
        $this->filesystem = new Filesystem();
    }

    public function isEnabled(): bool
    {
        return (bool) $this->getConfig(self::CONFIG_ENABLED);
    }

    /**
     * Maximum size of a resource in bytes, 0 means unlimited.
     */
    public function getMaxSize(): int
    {
        return max(0, (int) $this->getConfig(self::CONFIG_MAX_SIZE)) * 1024 * 1024;
    }

    /**
     * Retention period in seconds, 0 means unlimited (then only the core
     * "undoPeriod" applies, which removes the tl_undo records).
     */
    public function getPeriod(): int
    {
        return max(0, (int) $this->getConfig(self::CONFIG_PERIOD)) * 86400;
    }

    /**
     * Moves a resource (path relative to the project dir, e.g. "files/foo.jpg") into
     * the recycle bin and creates a tl_undo record for it.
     *
     * Returns null if the resource is not put into the recycle bin (not part of the
     * DBAFS or too large). In this case the core deletes it as usual.
     *
     * @throws \RuntimeException if moving fails; nothing has been changed then
     */
    public function moveToBin(string $path): int|null
    {
        $path = Path::canonicalize($path);
        $absolutePath = Path::join($this->projectDir, $path);

        if (!file_exists($absolutePath)) {
            return null;
        }

        $rows = $this->fetchRows($path);

        // Without a tl_files row there is no UUID to restore and the tl_undo label
        // would break (it expects the main record at index 0).
        if (!$rows) {
            $this->logger->info(\sprintf('File or folder "%s" is not part of the DBAFS and has been deleted without using the recycle bin', $path));

            return null;
        }

        $isDir = is_dir($absolutePath);
        [$size, $fileCount] = $this->measure($absolutePath, $isDir);
        $maxSize = $this->getMaxSize();

        if ($maxSize > 0 && $size > $maxSize) {
            $this->framework->getAdapter(Message::class)->addInfo($this->translator->trans(
                'MSC.filesRecycleBinTooLarge',
                [StringUtil::specialchars($path), $this->readableSize($maxSize)],
                'contao_default',
            ));

            $this->logger->info(\sprintf('File or folder "%s" exceeds the recycle bin size limit and has been deleted permanently', $path));

            return null;
        }

        $binDir = null;
        $binPath = null;
        $undoId = 0;

        $this->connection->beginTransaction();

        try {
            $this->connection->insert('tl_undo', [
                'pid' => $this->getUserId(),
                'tstamp' => time(),
                'fromTable' => self::TABLE,
                'query' => 'DELETE FROM '.self::TABLE.' WHERE id='.$rows[0]['id'],
                'affectedRows' => min(\count($rows), 65535),
                'data' => serialize([self::TABLE => $rows]),
                'preview' => $this->buildPreview($path, $isDir, $size, $fileCount),
            ]);

            $undoId = (int) $this->connection->lastInsertId();
            $binDir = $this->getBinDir($undoId);
            $binPath = $this->getBinPath($undoId, $path);

            $this->filesystem->mkdir(Path::getDirectory($binPath));

            $thumbnail = $isDir ? null : $this->preview->createThumbnail($absolutePath, $binDir);

            $this->filesystem->dumpFile(Path::join($binDir, 'meta.json'), json_encode([
                'undoId' => $undoId,
                'path' => $path,
                'uuid' => bin2hex((string) $rows[0]['uuid']),
                'type' => $isDir ? 'folder' : 'file',
                'rows' => \count($rows),
                'size' => $size,
                'files' => $fileCount,
                'public' => $isDir && is_file(Path::join($absolutePath, '.public')),
                'thumbnail' => $thumbnail,
                'deletedAt' => time(),
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

            // Last step: if this fails, nothing has been moved yet. Symfony falls back to
            // copy + delete if the storage dir is on a different file system.
            $this->filesystem->rename($absolutePath, $binPath);

            $this->connection->commit();
        } catch (\Throwable $e) {
            $this->connection->rollBack();

            // Move the resource back if it has been moved before the error occurred
            if (null !== $binPath && file_exists($binPath) && !file_exists($absolutePath)) {
                $this->filesystem->rename($binPath, $absolutePath);
            }

            if (null !== $binDir) {
                $this->filesystem->remove($binDir);
            }

            throw new \RuntimeException(\sprintf('Could not move "%s" to the recycle bin: %s', $path, $e->getMessage()), 0, $e);
        }

        // The core only removes the public symlink if the folder still exists, so we
        // have to do it ourselves (see DC_Folder::delete())
        if ($isDir) {
            $this->removePublicSymlink($path);
        }

        $this->logger->info(\sprintf('File or folder "%s" has been moved to the recycle bin (undo ID %d)', $path, $undoId));

        return $undoId;
    }

    /**
     * Renders the preview of a recycle bin entry at display time (current icons and
     * the language of the viewer). Returns null if the entry does not exist anymore.
     */
    public function renderPreview(int $undoId): string|null
    {
        $metaFile = Path::join($this->getBinDir($undoId), 'meta.json');

        if (!is_file($metaFile)) {
            return null;
        }

        try {
            $meta = json_decode((string) file_get_contents($metaFile), true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }

        return \is_array($meta) ? $this->preview->render($meta, $this->getBinDir($undoId)) : null;
    }

    /**
     * Called by the onundo_callback of tl_files for every restored row, after the
     * row has been re-inserted. DC_Table::undo() runs inside a database transaction,
     * so throwing an exception here rolls back all re-inserted rows.
     *
     * The physical resource is moved back after the last row, so that a failing
     * row insert never leaves a moved resource behind.
     */
    public function restoreRow(int $undoId, array $row): void
    {
        // The first row is always the root row (see fetchRows())
        $this->restoreState[$undoId] ??= $this->initRestore($undoId, $row);
        $state = &$this->restoreState[$undoId];

        $originalPath = $state['meta']['path'];
        $targetPath = $state['target'];

        // The original path is taken: adjust the paths of all restored rows
        if ($targetPath !== $originalPath) {
            $newPath = $this->remapPath((string) $row['path'], $originalPath, $targetPath);

            if ($newPath !== $row['path']) {
                $data = ['path' => $newPath];

                if ($newPath === $targetPath) {
                    $data['name'] = basename($targetPath);
                }

                $this->connection->update(self::TABLE, $data, ['id' => $row['id']]);
            }
        }

        ++$state['processed'];

        if ($state['processed'] >= (int) $state['meta']['rows']) {
            unset($this->restoreState[$undoId]);
            $this->finishRestore($undoId, $state['meta'], $targetPath);
        }
    }

    /**
     * Removes expired entries (see purgeExpired()) and orphaned entries (see
     * purgeOrphans()).
     *
     * @return int Number of removed entries
     */
    public function purge(): int
    {
        return $this->purgeExpired() + $this->purgeOrphans();
    }

    /**
     * Removes entries older than the retention period of the recycle bin together
     * with their tl_undo record, so the "Restore" list does not show entries that
     * cannot be restored anymore.
     */
    public function purgeExpired(): int
    {
        $period = $this->getPeriod();

        if ($period <= 0) {
            return 0;
        }

        $count = 0;

        foreach ($this->getEntryDirs() as $undoId => $dir) {
            if ($this->getDeletedAt($dir) >= time() - $period) {
                continue;
            }

            $this->removeEntry($undoId, $dir);
            ++$count;

            $this->logger->info(\sprintf('Recycle bin entry %d has expired and has been removed', $undoId));
        }

        return $count;
    }

    /**
     * Removes recycle bin entries whose tl_undo record no longer exists (e.g. purged
     * by the core after the "undoPeriod").
     *
     * Entries younger than $minAge seconds are skipped, because their tl_undo record
     * might not be committed yet.
     */
    public function purgeOrphans(int $minAge = 3600): int
    {
        $dirs = array_filter(
            $this->getEntryDirs(),
            static fn (string $dir): bool => filemtime($dir) < time() - $minAge,
        );

        if (!$dirs) {
            return 0;
        }

        $existing = $this->connection->fetchFirstColumn(
            'SELECT id FROM tl_undo WHERE fromTable = ? AND id IN (?)',
            [self::TABLE, array_keys($dirs)],
            [ParameterType::STRING, ArrayParameterType::INTEGER],
        );

        $orphans = array_diff_key($dirs, array_flip(array_map('intval', $existing)));

        foreach ($orphans as $undoId => $dir) {
            $this->filesystem->remove($dir);
            $this->logger->info(\sprintf('Recycle bin entry %d has no undo record anymore and has been removed', $undoId));
        }

        return \count($orphans);
    }

    /**
     * Removes all entries and their tl_undo records.
     *
     * @return array{entries: int, size: int} What has been removed
     */
    public function emptyBin(): array
    {
        $usage = $this->getUsage();

        foreach ($this->getEntryDirs() as $undoId => $dir) {
            $this->removeEntry($undoId, $dir);
        }

        $this->logger->info(\sprintf('The recycle bin has been emptied (%d entries, %d bytes)', $usage['entries'], $usage['size']));

        return $usage;
    }

    /**
     * @return array{entries: int, size: int} Number of entries and used disk space in bytes
     */
    public function getUsage(): array
    {
        $dirs = $this->getEntryDirs();
        $size = 0;

        if ($dirs) {
            foreach (Finder::create()->files()->ignoreDotFiles(false)->in(array_values($dirs)) as $file) {
                $size += $file->getSize();
            }
        }

        return ['entries' => \count($dirs), 'size' => $size];
    }

    /**
     * Returns the original path or, if it is taken, "name_restored.ext",
     * "name_restored_2.ext" and so on.
     */
    public function getAvailablePath(string $path): string
    {
        if (!file_exists(Path::join($this->projectDir, $path))) {
            return $path;
        }

        $dir = Path::getDirectory($path);
        $info = pathinfo(basename($path));
        $name = $info['filename'];
        $extension = isset($info['extension']) ? '.'.$info['extension'] : '';

        // Hidden files without extension, e.g. ".htaccess"
        if ('' === $name) {
            $name = basename($path);
            $extension = '';
        }

        for ($i = 1; ; ++$i) {
            $candidate = Path::join($dir, $name.'_restored'.($i > 1 ? '_'.$i : '').$extension);

            if (!file_exists(Path::join($this->projectDir, $candidate))) {
                return $candidate;
            }
        }
    }

    /**
     * @return array{meta: array<string, mixed>, target: string, processed: int}
     */
    private function initRestore(int $undoId, array $rootRow): array
    {
        // The undo button is already disabled by RestoreFilesVoter, but DC_Table::undo()
        // does not check permissions itself
        if (!$this->security->isGranted(ContaoCorePermissions::DC_PREFIX.self::TABLE, new CreateAction(self::TABLE, $rootRow))) {
            $this->framework->getAdapter(Message::class)->addError($this->translator->trans(
                'MSC.filesRecycleBinAccessDenied',
                [StringUtil::specialchars((string) $rootRow['path'])],
                'contao_default',
            ));

            throw new AccessDeniedException(\sprintf('Not allowed to restore "%s"', $rootRow['path']));
        }

        $metaFile = Path::join($this->getBinDir($undoId), 'meta.json');

        if (!is_file($metaFile)) {
            throw new \RuntimeException(\sprintf('The recycle bin entry for undo ID %d does not exist', $undoId));
        }

        $meta = json_decode((string) file_get_contents($metaFile), true, 512, JSON_THROW_ON_ERROR);

        if (!file_exists($this->getBinPath($undoId, $meta['path']))) {
            throw new \RuntimeException(\sprintf('The resource of recycle bin entry %d is missing', $undoId));
        }

        return [
            'meta' => $meta,
            'target' => $this->getAvailablePath($meta['path']),
            'processed' => 0,
        ];
    }

    private function finishRestore(int $undoId, array $meta, string $targetPath): void
    {
        $binPath = $this->getBinPath($undoId, $meta['path']);
        $absoluteTarget = Path::join($this->projectDir, $targetPath);
        $missingParents = $this->getMissingParents($targetPath);

        // If this fails, the exception rolls back the database and nothing has been moved
        $this->filesystem->mkdir(Path::getDirectory($absoluteTarget));
        $this->filesystem->rename($binPath, $absoluteTarget);

        try {
            // Recreated parent folders need tl_files rows (single paths only, so the
            // DBAFS does not touch the restored children)
            if ($missingParents) {
                $this->dbafsManager->sync(...$missingParents);
            }

            $this->updateParentUuid($targetPath, $meta['uuid']);

            if ('folder' === $meta['type'] && $this->containsPublicFolder($absoluteTarget)) {
                $this->framework->createInstance(Automator::class)->generateSymlinks();
            }
        } catch (\Throwable $e) {
            $this->filesystem->rename($absoluteTarget, $binPath);

            throw $e;
        }

        // Only the meta.json file is left. If the final commit of DC_Table::undo()
        // fails, the resource stays in files/ and the next DBAFS sync picks it up (with
        // a new UUID), so no data is lost.
        $this->filesystem->remove($this->getBinDir($undoId));

        if ($targetPath !== $meta['path']) {
            $this->framework->getAdapter(Message::class)->addInfo($this->translator->trans(
                'MSC.filesRecycleBinRestoredAs',
                [StringUtil::specialchars($meta['path']), StringUtil::specialchars($targetPath)],
                'contao_default',
            ));
        }

        $this->logger->info(\sprintf('File or folder "%s" has been restored from the recycle bin as "%s"', $meta['path'], $targetPath));
    }

    /**
     * Returns the tl_files rows of a resource and all its children, root row first.
     *
     * @return list<array<string, mixed>>
     */
    private function fetchRows(string $path): array
    {
        $like = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $path).'/%';

        return $this->connection->fetchAllAssociative(
            'SELECT * FROM '.self::TABLE.' WHERE path = ? OR path LIKE ? ORDER BY CASE WHEN path = ? THEN 0 ELSE 1 END, path',
            [$path, $like, $path],
        );
    }

    private function remapPath(string $path, string $from, string $to): string
    {
        if ($path === $from) {
            return $to;
        }

        if (str_starts_with($path, $from.'/')) {
            return $to.substr($path, \strlen($from));
        }

        return $path;
    }

    /**
     * @return list<string> Missing parent folders below the upload path, top-down
     */
    private function getMissingParents(string $path): array
    {
        $missing = [];

        for ($dir = Path::getDirectory($path); $dir !== $this->uploadPath && Path::isBasePath($this->uploadPath, $dir); $dir = Path::getDirectory($dir)) {
            if (!is_dir(Path::join($this->projectDir, $dir))) {
                array_unshift($missing, $dir);
            }
        }

        return $missing;
    }

    /**
     * Points the pid of the restored root row to the current parent folder, which
     * may have been recreated with a new UUID in the meantime.
     */
    private function updateParentUuid(string $path, string $uuidHex): void
    {
        $parent = Path::getDirectory($path);
        $parentUuid = null;

        if ($parent !== $this->uploadPath) {
            $parentUuid = $this->connection->fetchOne('SELECT uuid FROM '.self::TABLE.' WHERE path = ? AND type = ?', [$parent, 'folder']);

            if (false === $parentUuid) {
                throw new \RuntimeException(\sprintf('The parent folder "%s" is not part of the DBAFS', $parent));
            }
        }

        $this->connection->update(self::TABLE, ['pid' => $parentUuid], ['uuid' => hex2bin($uuidHex)]);
    }

    /**
     * @return array{int, int} Size in bytes and number of files
     */
    private function measure(string $absolutePath, bool $isDir): array
    {
        if (!$isDir) {
            return [(int) filesize($absolutePath), 1];
        }

        $size = 0;
        $count = 0;

        foreach (Finder::create()->files()->ignoreDotFiles(false)->in($absolutePath) as $file) {
            $size += $file->getSize();
            ++$count;
        }

        return [$size, $count];
    }

    private function buildPreview(string $path, bool $isDir, int $size, int $fileCount): string
    {
        $details = $isDir
            ? $this->translator->trans(1 === $fileCount ? 'MSC.filesRecycleBinPreviewFolderOne' : 'MSC.filesRecycleBinPreviewFolder', [$fileCount, $this->readableSize($size)], 'contao_default')
            : $this->translator->trans('MSC.filesRecycleBinPreviewFile', [$this->readableSize($size)], 'contao_default');

        return \sprintf('<p><strong>%s</strong><br>%s</p>', StringUtil::specialchars($path), StringUtil::specialchars($details));
    }

    private function readableSize(int $bytes): string
    {
        return (string) $this->framework->getAdapter(System::class)->getReadableSize($bytes);
    }

    private function removePublicSymlink(string $path): void
    {
        $link = Path::join($this->webDir, $path);

        if (is_link($link)) {
            $this->filesystem->remove($link);
        }
    }

    private function containsPublicFolder(string $absolutePath): bool
    {
        return Finder::create()->files()->ignoreDotFiles(false)->name('.public')->in($absolutePath)->hasResults();
    }

    /**
     * @return array<int, string> Entry directories by undo ID
     */
    private function getEntryDirs(): array
    {
        if (!is_dir($this->storageDir)) {
            return [];
        }

        $dirs = [];

        foreach (Finder::create()->directories()->depth(0)->in($this->storageDir) as $dir) {
            if (ctype_digit($dir->getFilename())) {
                $dirs[(int) $dir->getFilename()] = $dir->getPathname();
            }
        }

        ksort($dirs);

        return $dirs;
    }

    /**
     * Deletion time from meta.json, falls back to the modification time.
     */
    private function getDeletedAt(string $dir): int
    {
        $metaFile = Path::join($dir, 'meta.json');

        if (is_file($metaFile)) {
            $meta = json_decode((string) file_get_contents($metaFile), true);

            if (\is_array($meta) && isset($meta['deletedAt'])) {
                return (int) $meta['deletedAt'];
            }
        }

        return (int) filemtime($dir);
    }

    /**
     * Removes the tl_undo record first: an undo record without resource would fail
     * on restore, a resource without undo record is purged as orphan.
     */
    private function removeEntry(int $undoId, string $dir): void
    {
        $this->connection->delete('tl_undo', ['id' => $undoId, 'fromTable' => self::TABLE]);
        $this->filesystem->remove($dir);
    }

    private function getConfig(string $key): mixed
    {
        $this->framework->initialize();

        return $this->framework->getAdapter(Config::class)->get($key);
    }

    private function getBinDir(int $undoId): string
    {
        return Path::join($this->storageDir, (string) $undoId);
    }

    private function getBinPath(int $undoId, string $originalPath): string
    {
        return Path::join($this->getBinDir($undoId), 'data', basename($originalPath));
    }

    private function getUserId(): int
    {
        $user = $this->security->getUser();

        return $user instanceof BackendUser ? (int) $user->id : 0;
    }
}
