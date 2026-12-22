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

namespace Plakart\ContaoFilesRecycleBinBundle\Tests\RecycleBin;

use Contao\Automator;
use Contao\BackendUser;
use Contao\Config;
use Contao\CoreBundle\Exception\AccessDeniedException;
use Contao\CoreBundle\Filesystem\Dbafs\ChangeSet\ChangeSet;
use Contao\CoreBundle\Filesystem\Dbafs\DbafsManager;
use Contao\CoreBundle\Security\DataContainer\CreateAction;
use Contao\Message;
use Contao\System;
use Contao\TestCase\ContaoTestCase;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Plakart\ContaoFilesRecycleBinBundle\RecycleBin\Preview;
use Plakart\ContaoFilesRecycleBinBundle\RecycleBin\RecycleBin;
use Psr\Log\NullLogger;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Contracts\Translation\TranslatorInterface;

class RecycleBinTest extends ContaoTestCase
{
    private const UUID = '0a7f98c2fe0b11f19476c79b0e10ae13';

    private string $projectDir;

    private string $storageDir;

    private Filesystem $filesystem;

    protected function setUp(): void
    {
        parent::setUp();

        $this->filesystem = new Filesystem();
        $this->projectDir = sys_get_temp_dir().'/recycle-bin-test-'.bin2hex(random_bytes(4));
        $this->storageDir = $this->projectDir.'/var/files-recycle-bin';

        $this->filesystem->mkdir([$this->projectDir.'/files', $this->projectDir.'/public']);
    }

    protected function tearDown(): void
    {
        $this->filesystem->remove($this->projectDir);

        parent::tearDown();
    }

    public function testIsEnabledAndMaxSizeReadTheConfig(): void
    {
        $recycleBin = $this->createRecycleBin(config: [RecycleBin::CONFIG_ENABLED => '', RecycleBin::CONFIG_MAX_SIZE => '5', RecycleBin::CONFIG_PERIOD => '7']);

        $this->assertFalse($recycleBin->isEnabled());
        $this->assertSame(5 * 1024 * 1024, $recycleBin->getMaxSize());
        $this->assertSame(7 * 86400, $recycleBin->getPeriod());

        $recycleBin = $this->createRecycleBin(config: [RecycleBin::CONFIG_ENABLED => true, RecycleBin::CONFIG_MAX_SIZE => null, RecycleBin::CONFIG_PERIOD => '-1']);

        $this->assertTrue($recycleBin->isEnabled());
        $this->assertSame(0, $recycleBin->getMaxSize());
        $this->assertSame(0, $recycleBin->getPeriod());
    }

    public function testMovesAFileToTheRecycleBin(): void
    {
        $this->filesystem->dumpFile($this->projectDir.'/files/foo.txt', 'foo');

        $rows = [$this->row(5, 'files/foo.txt')];
        $insert = null;

        $connection = $this->createMock(Connection::class);
        $connection->method('fetchAllAssociative')->willReturn($rows);
        $connection->expects($this->once())->method('beginTransaction');
        $connection->expects($this->once())->method('commit');
        $connection->expects($this->never())->method('rollBack');
        $connection->method('lastInsertId')->willReturn('42');

        $connection
            ->expects($this->once())
            ->method('insert')
            ->willReturnCallback(static function (string $table, array $data) use (&$insert): int {
                $insert = [$table, $data];

                return 1;
            })
        ;

        $preview = $this->createMock(Preview::class);

        $preview
            ->expects($this->once())
            ->method('createThumbnail')
            ->with($this->projectDir.'/files/foo.txt', $this->storageDir.'/42')
            ->willReturn(['file' => 'thumbnail.jpg', 'width' => 100, 'height' => 75])
        ;

        $undoId = $this->createRecycleBin($connection, preview: $preview)->moveToBin('files/foo.txt');

        $this->assertSame(42, $undoId);
        $this->assertFileDoesNotExist($this->projectDir.'/files/foo.txt');
        $this->assertSame('foo', file_get_contents($this->storageDir.'/42/data/foo.txt'));

        [$table, $data] = $insert;

        $this->assertSame('tl_undo', $table);
        $this->assertSame(3, $data['pid']);
        $this->assertSame('tl_files', $data['fromTable']);
        $this->assertSame('DELETE FROM tl_files WHERE id=5', $data['query']);
        $this->assertSame(1, $data['affectedRows']);
        $this->assertSame(['tl_files' => $rows], unserialize($data['data']));
        $this->assertStringContainsString('files/foo.txt', $data['preview']);
        $this->assertStringContainsString('MSC.filesRecycleBinPreviewFile', $data['preview']);

        $meta = json_decode((string) file_get_contents($this->storageDir.'/42/meta.json'), true);

        $this->assertSame('files/foo.txt', $meta['path']);
        $this->assertSame(self::UUID, $meta['uuid']);
        $this->assertSame('file', $meta['type']);
        $this->assertSame(1, $meta['rows']);
        $this->assertSame(3, $meta['size']);
        $this->assertSame(1, $meta['files']);
        $this->assertFalse($meta['public']);
        $this->assertSame(['file' => 'thumbnail.jpg', 'width' => 100, 'height' => 75], $meta['thumbnail']);
    }

    public function testMovesAFolderAndRemovesItsPublicSymlink(): void
    {
        $this->filesystem->dumpFile($this->projectDir.'/files/folder/a.txt', 'a');
        $this->filesystem->dumpFile($this->projectDir.'/files/folder/sub/b.txt', 'bb');
        $this->filesystem->dumpFile($this->projectDir.'/files/folder/.public', '');
        $this->filesystem->symlink($this->projectDir.'/files/folder', $this->projectDir.'/public/files/folder');

        $rows = [
            $this->row(1, 'files/folder', 'folder'),
            $this->row(2, 'files/folder/a.txt'),
            $this->row(3, 'files/folder/sub', 'folder'),
            $this->row(4, 'files/folder/sub/b.txt'),
        ];

        $preview = null;

        $connection = $this->createStub(Connection::class);
        $connection->method('fetchAllAssociative')->willReturn($rows);
        $connection->method('lastInsertId')->willReturn('7');

        $connection
            ->method('insert')
            ->willReturnCallback(static function (string $table, array $data) use (&$preview): int {
                $preview = $data['preview'];

                return 1;
            })
        ;

        $this->createRecycleBin($connection)->moveToBin('files/folder');

        $this->assertDirectoryDoesNotExist($this->projectDir.'/files/folder');
        $this->assertFileExists($this->storageDir.'/7/data/folder/sub/b.txt');
        $this->assertFalse(is_link($this->projectDir.'/public/files/folder'));

        // Three files (including .public), three bytes
        $this->assertStringContainsString('MSC.filesRecycleBinPreviewFolder:3|3 B', $preview);

        $meta = json_decode((string) file_get_contents($this->storageDir.'/7/meta.json'), true);

        $this->assertSame('folder', $meta['type']);
        $this->assertSame(4, $meta['rows']);
        $this->assertSame(3, $meta['files']);
        $this->assertTrue($meta['public']);
        $this->assertNull($meta['thumbnail']);
    }

    public function testRendersThePreviewOfAnExistingEntry(): void
    {
        $this->createBinEntry(42, 'files/foo.txt', 1);

        $preview = $this->createMock(Preview::class);

        $preview
            ->expects($this->once())
            ->method('render')
            ->with($this->callback(static fn (array $meta): bool => 'files/foo.txt' === $meta['path']), $this->storageDir.'/42')
            ->willReturn('<div>preview</div>')
        ;

        $recycleBin = $this->createRecycleBin(preview: $preview);

        $this->assertSame('<div>preview</div>', $recycleBin->renderPreview(42));
        $this->assertNull($recycleBin->renderPreview(99));
    }

    public function testSkipsResourcesThatAreNotPartOfTheDbafs(): void
    {
        $this->filesystem->dumpFile($this->projectDir.'/files/foo.txt', 'foo');

        $connection = $this->createMock(Connection::class);
        $connection->method('fetchAllAssociative')->willReturn([]);
        $connection->expects($this->never())->method('insert');

        $this->assertNull($this->createRecycleBin($connection)->moveToBin('files/foo.txt'));
        $this->assertFileExists($this->projectDir.'/files/foo.txt');
    }

    public function testSkipsMissingResources(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects($this->never())->method('fetchAllAssociative');

        $this->assertNull($this->createRecycleBin($connection)->moveToBin('files/missing.txt'));
    }

    public function testSkipsResourcesExceedingTheSizeLimit(): void
    {
        $this->filesystem->dumpFile($this->projectDir.'/files/big.bin', str_repeat('x', 1024 * 1024 + 1));

        $connection = $this->createMock(Connection::class);
        $connection->method('fetchAllAssociative')->willReturn([$this->row(1, 'files/big.bin')]);
        $connection->expects($this->never())->method('insert');

        $message = $this->createAdapterMock(['addInfo', 'addError']);
        $message->expects($this->once())->method('addInfo')->with($this->stringContains('MSC.filesRecycleBinTooLarge:files/big.bin'));

        $recycleBin = $this->createRecycleBin($connection, config: [RecycleBin::CONFIG_MAX_SIZE => 1], message: $message);

        $this->assertNull($recycleBin->moveToBin('files/big.bin'));
        $this->assertFileExists($this->projectDir.'/files/big.bin');
    }

    public function testRollsBackAndKeepsTheResourceIfMovingFails(): void
    {
        $this->filesystem->dumpFile($this->projectDir.'/files/foo.txt', 'foo');

        $connection = $this->createMock(Connection::class);
        $connection->method('fetchAllAssociative')->willReturn([$this->row(5, 'files/foo.txt')]);
        $connection->method('lastInsertId')->willReturn('42');
        $connection->method('insert')->willReturn(1);
        $connection->method('commit')->willThrowException(new \RuntimeException('Commit failed'));
        $connection->expects($this->once())->method('rollBack');

        try {
            $this->createRecycleBin($connection)->moveToBin('files/foo.txt');
            $this->fail('Expected a RuntimeException');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Commit failed', $e->getMessage());
        }

        $this->assertSame('foo', file_get_contents($this->projectDir.'/files/foo.txt'));
        $this->assertDirectoryDoesNotExist($this->storageDir.'/42');
    }

    public function testRestoresAFile(): void
    {
        $this->createBinEntry(42, 'files/foo.txt', 1);
        $this->filesystem->mkdir($this->projectDir.'/files');

        $updates = [];

        $connection = $this->createMock(Connection::class);
        $connection->expects($this->never())->method('fetchOne');

        $connection
            ->method('update')
            ->willReturnCallback(static function (string $table, array $data, array $criteria) use (&$updates): int {
                $updates[] = [$table, $data, $criteria];

                return 1;
            })
        ;

        $dbafsManager = $this->createMock(DbafsManager::class);
        $dbafsManager->expects($this->never())->method('sync');

        $recycleBin = $this->createRecycleBin($connection, dbafsManager: $dbafsManager);
        $recycleBin->restoreRow(42, $this->row(5, 'files/foo.txt'));

        $this->assertSame('content', file_get_contents($this->projectDir.'/files/foo.txt'));
        $this->assertDirectoryDoesNotExist($this->storageDir.'/42');

        // Only the parent UUID is updated (file in the upload root: no parent)
        $this->assertSame([['tl_files', ['pid' => null], ['uuid' => hex2bin(self::UUID)]]], $updates);
    }

    public function testRestoresWithASuffixIfThePathIsTaken(): void
    {
        $this->createBinEntry(42, 'files/folder', 3, true);
        $this->filesystem->dumpFile($this->projectDir.'/files/folder/new.txt', 'new');
        $this->filesystem->mkdir($this->projectDir.'/files/folder_restored');

        $updates = [];

        $connection = $this->createStub(Connection::class);

        $connection
            ->method('update')
            ->willReturnCallback(static function (string $table, array $data, array $criteria) use (&$updates): int {
                $updates[] = [$data, $criteria];

                return 1;
            })
        ;

        $message = $this->createAdapterMock(['addInfo', 'addError']);
        $message->expects($this->once())->method('addInfo')->with('MSC.filesRecycleBinRestoredAs:files/folder|files/folder_restored_2');

        $recycleBin = $this->createRecycleBin($connection, message: $message);

        // Rows are re-inserted root first, the resource is moved after the last row
        $recycleBin->restoreRow(42, $this->row(1, 'files/folder', 'folder'));
        $this->assertDirectoryDoesNotExist($this->projectDir.'/files/folder_restored_2');

        $recycleBin->restoreRow(42, $this->row(2, 'files/folder/sub', 'folder'));
        $recycleBin->restoreRow(42, $this->row(3, 'files/folder/sub/b.txt'));

        $this->assertFileExists($this->projectDir.'/files/folder_restored_2/sub/b.txt');
        $this->assertFileExists($this->projectDir.'/files/folder/new.txt');

        $this->assertSame(
            [
                [['path' => 'files/folder_restored_2', 'name' => 'folder_restored_2'], ['id' => 1]],
                [['path' => 'files/folder_restored_2/sub'], ['id' => 2]],
                [['path' => 'files/folder_restored_2/sub/b.txt'], ['id' => 3]],
                [['pid' => null], ['uuid' => hex2bin(self::UUID)]],
            ],
            $updates,
        );
    }

    public function testRecreatesMissingParentFolders(): void
    {
        $this->createBinEntry(42, 'files/a/b/foo.txt', 1);
        $parentUuid = random_bytes(16);

        $connection = $this->createMock(Connection::class);
        $connection->expects($this->once())->method('fetchOne')->with($this->anything(), ['files/a/b', 'folder'])->willReturn($parentUuid);
        $connection->expects($this->once())->method('update')->with('tl_files', ['pid' => $parentUuid], ['uuid' => hex2bin(self::UUID)]);

        $dbafsManager = $this->createMock(DbafsManager::class);
        $dbafsManager->expects($this->once())->method('sync')->with('files/a', 'files/a/b')->willReturn(ChangeSet::createEmpty());

        $recycleBin = $this->createRecycleBin($connection, dbafsManager: $dbafsManager);
        $recycleBin->restoreRow(42, $this->row(5, 'files/a/b/foo.txt'));

        $this->assertFileExists($this->projectDir.'/files/a/b/foo.txt');
    }

    public function testRegeneratesSymlinksWhenRestoringAPublicFolder(): void
    {
        $this->createBinEntry(42, 'files/folder', 1, true);
        $this->filesystem->dumpFile($this->storageDir.'/42/data/folder/.public', '');

        $automator = $this->createMock(Automator::class);
        $automator->expects($this->once())->method('generateSymlinks');

        $recycleBin = $this->createRecycleBin(automator: $automator);
        $recycleBin->restoreRow(42, $this->row(1, 'files/folder', 'folder'));

        $this->assertFileExists($this->projectDir.'/files/folder/.public');
    }

    public function testMovesTheResourceBackIfFinishingTheRestoreFails(): void
    {
        $this->createBinEntry(42, 'files/a/foo.txt', 1);

        $connection = $this->createStub(Connection::class);
        $connection->method('fetchOne')->willReturn(false);

        $dbafsManager = $this->createStub(DbafsManager::class);
        $dbafsManager->method('sync')->willReturn(ChangeSet::createEmpty());

        $recycleBin = $this->createRecycleBin($connection, dbafsManager: $dbafsManager);

        try {
            $recycleBin->restoreRow(42, $this->row(5, 'files/a/foo.txt'));
            $this->fail('Expected a RuntimeException');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('is not part of the DBAFS', $e->getMessage());
        }

        $this->assertFileDoesNotExist($this->projectDir.'/files/a/foo.txt');
        $this->assertFileExists($this->storageDir.'/42/data/foo.txt');
    }

    public function testDeniesTheRestoreWithoutPermission(): void
    {
        $this->createBinEntry(42, 'files/foo.txt', 1);

        $security = $this->createMock(Security::class);

        $security
            ->expects($this->once())
            ->method('isGranted')
            ->with('contao_dc.tl_files', $this->callback(static fn (CreateAction $action): bool => 'files/foo.txt' === $action->getNew()['path']))
            ->willReturn(false)
        ;

        $message = $this->createAdapterMock(['addInfo', 'addError']);
        $message->expects($this->once())->method('addError')->with('MSC.filesRecycleBinAccessDenied:files/foo.txt');

        $recycleBin = $this->createRecycleBin(security: $security, message: $message);

        $this->expectException(AccessDeniedException::class);

        try {
            $recycleBin->restoreRow(42, $this->row(5, 'files/foo.txt'));
        } finally {
            $this->assertFileExists($this->storageDir.'/42/data/foo.txt');
            $this->assertFileDoesNotExist($this->projectDir.'/files/foo.txt');
        }
    }

    public function testFailsIfTheBinEntryIsMissing(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('does not exist');

        $this->createRecycleBin()->restoreRow(99, $this->row(5, 'files/foo.txt'));
    }

    public function testFailsIfTheResourceOfTheBinEntryIsMissing(): void
    {
        $this->createBinEntry(42, 'files/foo.txt', 1);
        $this->filesystem->remove($this->storageDir.'/42/data');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('is missing');

        $this->createRecycleBin()->restoreRow(42, $this->row(5, 'files/foo.txt'));
    }

    /**
     * @param list<string> $existing
     */
    #[DataProvider('availablePathProvider')]
    public function testFindsAnAvailablePath(string $path, array $existing, string $expected): void
    {
        foreach ($existing as $file) {
            $this->filesystem->dumpFile($this->projectDir.'/'.$file, '');
        }

        $this->assertSame($expected, $this->createRecycleBin()->getAvailablePath($path));
    }

    public static function availablePathProvider(): iterable
    {
        yield 'free path' => ['files/foo.jpg', [], 'files/foo.jpg'];
        yield 'file with extension' => ['files/foo.jpg', ['files/foo.jpg'], 'files/foo_restored.jpg'];
        yield 'second collision' => ['files/foo.jpg', ['files/foo.jpg', 'files/foo_restored.jpg'], 'files/foo_restored_2.jpg'];
        yield 'third collision' => ['files/foo.jpg', ['files/foo.jpg', 'files/foo_restored.jpg', 'files/foo_restored_2.jpg'], 'files/foo_restored_3.jpg'];
        yield 'multiple dots' => ['files/foo.tar.gz', ['files/foo.tar.gz'], 'files/foo.tar_restored.gz'];
        yield 'no extension' => ['files/folder/README', ['files/folder/README'], 'files/folder/README_restored'];
        yield 'hidden file' => ['files/.htaccess', ['files/.htaccess'], 'files/.htaccess_restored'];
    }

    public function testPurgesOrphanedBinEntries(): void
    {
        foreach ([1, 2, 3, 4] as $id) {
            $this->filesystem->mkdir($this->storageDir.'/'.$id);
        }

        $this->filesystem->mkdir($this->storageDir.'/not-an-id');
        $this->filesystem->touch([$this->storageDir.'/1', $this->storageDir.'/2', $this->storageDir.'/3', $this->storageDir.'/not-an-id'], time() - 7200);

        $connection = $this->createMock(Connection::class);

        $connection
            ->expects($this->once())
            ->method('fetchFirstColumn')
            ->with($this->anything(), $this->callback(static function (array $params): bool {
                $ids = $params[1];
                sort($ids);

                return 'tl_files' === $params[0] && [1, 2, 3] === $ids;
            }))
            ->willReturn(['2'])
        ;

        $this->assertSame(2, $this->createRecycleBin($connection)->purgeOrphans());

        $this->assertDirectoryDoesNotExist($this->storageDir.'/1');
        $this->assertDirectoryExists($this->storageDir.'/2');
        $this->assertDirectoryDoesNotExist($this->storageDir.'/3');
        $this->assertDirectoryExists($this->storageDir.'/4'); // too young
        $this->assertDirectoryExists($this->storageDir.'/not-an-id');
    }

    public function testPurgesExpiredEntriesTogetherWithTheirUndoRecord(): void
    {
        $this->createBinEntry(1, 'files/old.txt', 1, deletedAt: time() - 31 * 86400);
        $this->createBinEntry(2, 'files/new.txt', 1, deletedAt: time() - 29 * 86400);

        // Without deletedAt, the modification time is used
        $this->filesystem->mkdir($this->storageDir.'/3');
        $this->filesystem->touch($this->storageDir.'/3', time() - 40 * 86400);

        $deleted = [];

        $connection = $this->createMock(Connection::class);

        $connection
            ->expects($this->exactly(2))
            ->method('delete')
            ->willReturnCallback(static function (string $table, array $criteria) use (&$deleted): int {
                $deleted[] = [$table, $criteria];

                return 1;
            })
        ;

        $recycleBin = $this->createRecycleBin($connection, config: [RecycleBin::CONFIG_PERIOD => 30]);

        $this->assertSame(2, $recycleBin->purgeExpired());
        $this->assertSame([['tl_undo', ['id' => 1, 'fromTable' => 'tl_files']], ['tl_undo', ['id' => 3, 'fromTable' => 'tl_files']]], $deleted);
        $this->assertDirectoryDoesNotExist($this->storageDir.'/1');
        $this->assertDirectoryExists($this->storageDir.'/2');
        $this->assertDirectoryDoesNotExist($this->storageDir.'/3');
    }

    public function testDoesNotPurgeExpiredEntriesWithoutPeriod(): void
    {
        $this->createBinEntry(1, 'files/old.txt', 1, deletedAt: 0);

        $connection = $this->createMock(Connection::class);
        $connection->expects($this->never())->method('delete');

        $this->assertSame(0, $this->createRecycleBin($connection, config: [RecycleBin::CONFIG_PERIOD => 0])->purgeExpired());
        $this->assertDirectoryExists($this->storageDir.'/1');
    }

    public function testPurgeRemovesExpiredAndOrphanedEntries(): void
    {
        $this->createBinEntry(1, 'files/expired.txt', 1, deletedAt: time() - 31 * 86400);
        $this->createBinEntry(2, 'files/orphan.txt', 1);
        $this->filesystem->touch($this->storageDir.'/2', time() - 7200);

        $connection = $this->createMock(Connection::class);
        $connection->expects($this->once())->method('delete')->with('tl_undo', ['id' => 1, 'fromTable' => 'tl_files']);
        $connection->expects($this->once())->method('fetchFirstColumn')->willReturn([]);

        $this->assertSame(2, $this->createRecycleBin($connection, config: [RecycleBin::CONFIG_PERIOD => 30])->purge());
        $this->assertDirectoryDoesNotExist($this->storageDir.'/2');
    }

    public function testReportsTheUsage(): void
    {
        $this->assertSame(['entries' => 0, 'size' => 0], $this->createRecycleBin()->getUsage());

        $this->createBinEntry(1, 'files/foo.txt', 1); // "content" = 7 bytes + meta.json
        $this->createBinEntry(2, 'files/bar.txt', 1);

        $usage = $this->createRecycleBin()->getUsage();
        $metaSize = filesize($this->storageDir.'/1/meta.json') + filesize($this->storageDir.'/2/meta.json');

        $this->assertSame(['entries' => 2, 'size' => 14 + $metaSize], $usage);
    }

    public function testEmptiesTheRecycleBin(): void
    {
        $this->createBinEntry(1, 'files/foo.txt', 1);
        $this->createBinEntry(2, 'files/bar.txt', 1);

        $connection = $this->createMock(Connection::class);
        $connection->expects($this->exactly(2))->method('delete')->with('tl_undo', $this->callback(static fn (array $c): bool => 'tl_files' === $c['fromTable']));

        $removed = $this->createRecycleBin($connection)->emptyBin();

        $this->assertSame(2, $removed['entries']);
        $this->assertGreaterThan(14, $removed['size']);
        $this->assertSame([], array_values(array_diff(scandir($this->storageDir), ['.', '..'])));
    }

    public function testPurgeDoesNothingWithoutStorageDir(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects($this->never())->method('fetchFirstColumn');

        $this->assertSame(0, $this->createRecycleBin($connection)->purgeOrphans());
    }

    /**
     * @param array<string, mixed> $config
     */
    private function createRecycleBin(
        Connection|null $connection = null,
        DbafsManager|null $dbafsManager = null,
        Security|null $security = null,
        array $config = [],
        mixed $message = null,
        Automator|null $automator = null,
        Preview|null $preview = null,
    ): RecycleBin {
        $configAdapter = $this->createAdapterStub(['get']);
        $configAdapter->method('get')->willReturnCallback(static fn (string $key) => $config[$key] ?? null);

        $systemAdapter = $this->createAdapterStub(['getReadableSize']);
        $systemAdapter->method('getReadableSize')->willReturnCallback(static fn (int $size): string => $size.' B');

        $framework = $this->createContaoFrameworkStub(
            [
                Config::class => $configAdapter,
                System::class => $systemAdapter,
                Message::class => $message ?? $this->createAdapterStub(['addInfo', 'addError']),
            ],
            [Automator::class => $automator ?? $this->createStub(Automator::class)],
        );

        if (null === $security) {
            $security = $this->createStub(Security::class);
            $security->method('isGranted')->willReturn(true);
            $security->method('getUser')->willReturn($this->createClassWithPropertiesStub(BackendUser::class, ['id' => 3]));
        }

        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(static fn (string $id, array $parameters = []): string => $id.':'.implode('|', $parameters));

        return new RecycleBin(
            $connection ?? $this->createStub(Connection::class),
            $framework,
            $security,
            $translator,
            $dbafsManager ?? $this->createStub(DbafsManager::class),
            $preview ?? $this->createStub(Preview::class),
            new NullLogger(),
            $this->projectDir,
            $this->storageDir,
            'files',
            $this->projectDir.'/public',
        );
    }

    private function createBinEntry(int $undoId, string $path, int $rows, bool $isDir = false, int|null $deletedAt = null): void
    {
        $dataPath = $this->storageDir.'/'.$undoId.'/data/'.basename($path);

        if ($isDir) {
            $this->filesystem->dumpFile($dataPath.'/sub/b.txt', 'b');
        } else {
            $this->filesystem->dumpFile($dataPath, 'content');
        }

        $this->filesystem->dumpFile($this->storageDir.'/'.$undoId.'/meta.json', json_encode([
            'undoId' => $undoId,
            'path' => $path,
            'uuid' => self::UUID,
            'type' => $isDir ? 'folder' : 'file',
            'rows' => $rows,
            'deletedAt' => $deletedAt ?? time(),
        ]));
    }

    /**
     * @return array<string, mixed>
     */
    private function row(int $id, string $path, string $type = 'file'): array
    {
        return [
            'id' => $id,
            'pid' => null,
            'uuid' => 1 === $id || 5 === $id ? hex2bin(self::UUID) : random_bytes(16),
            'type' => $type,
            'path' => $path,
            'name' => basename($path),
        ];
    }
}
