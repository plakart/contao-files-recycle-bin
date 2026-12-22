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

use Contao\DC_Table;
use Contao\TestCase\ContaoTestCase;
use Plakart\ContaoFilesRecycleBinBundle\EventListener\DataContainer\RestoreFromRecycleBinListener;
use Plakart\ContaoFilesRecycleBinBundle\RecycleBin\RecycleBin;

class RestoreFromRecycleBinListenerTest extends ContaoTestCase
{
    public function testPassesTheUndoIdAndTheRow(): void
    {
        $row = ['id' => 5, 'path' => 'files/foo.txt'];

        $recycleBin = $this->createMock(RecycleBin::class);
        $recycleBin->expects($this->once())->method('restoreRow')->with(42, $row);

        // $dc is the tl_undo data container, its ID is the undo ID
        $dc = $this->createClassWithPropertiesStub(DC_Table::class, ['id' => '42']);

        (new RestoreFromRecycleBinListener($recycleBin))('tl_files', $row, $dc);
    }
}
