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

namespace Plakart\ContaoFilesRecycleBinBundle\Tests\EventListener\DataContainer;

use Contao\DataContainer;
use PHPUnit\Framework\TestCase;
use Plakart\ContaoFilesRecycleBinBundle\EventListener\DataContainer\UndoLabelListener;
use Plakart\ContaoFilesRecycleBinBundle\RecycleBin\RecycleBin;

class UndoLabelListenerTest extends TestCase
{
    public function testReplacesThePreviewOfRecycleBinEntries(): void
    {
        $recycleBin = $this->createMock(RecycleBin::class);
        $recycleBin->expects($this->once())->method('renderPreview')->with(42)->willReturn('<div>new</div>');

        $listener = new UndoLabelListener($this->createInner(), $recycleBin);

        $this->assertSame('<div>new</div>', $listener(['id' => '42', 'fromTable' => 'tl_files', 'preview' => 'old'], '', $this->createStub(DataContainer::class)));
    }

    public function testKeepsTheStoredPreviewIfTheEntryIsGone(): void
    {
        $recycleBin = $this->createStub(RecycleBin::class);
        $recycleBin->method('renderPreview')->willReturn(null);

        $listener = new UndoLabelListener($this->createInner(), $recycleBin);

        $this->assertSame('old', $listener(['id' => '42', 'fromTable' => 'tl_files', 'preview' => 'old'], '', $this->createStub(DataContainer::class)));
    }

    public function testDoesNotTouchOtherTables(): void
    {
        $recycleBin = $this->createMock(RecycleBin::class);
        $recycleBin->expects($this->never())->method('renderPreview');

        $listener = new UndoLabelListener($this->createInner(), $recycleBin);

        $this->assertSame('old', $listener(['id' => '42', 'fromTable' => 'tl_content', 'preview' => 'old'], '', $this->createStub(DataContainer::class)));
    }

    /**
     * Stands in for the core listener, returns the preview it got.
     */
    private function createInner(): object
    {
        return new class() {
            public function __invoke(array $row, string $label, DataContainer $dc): string
            {
                return $row['preview'];
            }
        };
    }
}
