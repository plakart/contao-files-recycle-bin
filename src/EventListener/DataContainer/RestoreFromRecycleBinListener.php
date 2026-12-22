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

namespace Plakart\ContaoFilesRecycleBinBundle\EventListener\DataContainer;

use Contao\CoreBundle\DependencyInjection\Attribute\AsCallback;
use Contao\DataContainer;
use Plakart\ContaoFilesRecycleBinBundle\RecycleBin\RecycleBin;

/**
 * DC_Table::undo() (module "Restore", table tl_undo) re-inserts the stored tl_files
 * rows and calls this callback after each row. $dc is the tl_undo data container,
 * so $dc->id is the undo ID.
 *
 * Restoring works even if the recycle bin has been disabled in the meantime.
 */
#[AsCallback(table: 'tl_files', target: 'config.onundo')]
class RestoreFromRecycleBinListener
{
    public function __construct(private readonly RecycleBin $recycleBin)
    {
    }

    public function __invoke(string $table, array $row, DataContainer $dc): void
    {
        $this->recycleBin->restoreRow((int) $dc->id, $row);
    }
}
