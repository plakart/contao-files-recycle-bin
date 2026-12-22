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

$GLOBALS['TL_LANG']['tl_settings']['filesRecycleBin'] = ['Enable the recycle bin for files', 'Deleted files and folders are moved to a recycle bin and can be restored in the "Restore" module. They keep using disk space until the retention period expires.'];
$GLOBALS['TL_LANG']['tl_settings']['filesRecycleBinMaxSize'] = ['Recycle bin size limit (MB)', 'Larger files and folders are deleted permanently. 0 = no limit.'];
$GLOBALS['TL_LANG']['tl_settings']['files_recycle_bin_legend'] = 'Recycle bin for files';
$GLOBALS['TL_LANG']['tl_settings']['filesRecycleBinPeriod'] = ['Retention period (days)', 'Entries are removed from the recycle bin and the "Restore" module after this time. It cannot be longer than the "Storage time for undo steps" (timeout values). 0 = only that storage time applies.'];
$GLOBALS['TL_LANG']['tl_settings']['filesRecycleBinUsage'] = ['Used disk space', 'Emptying removes all entries permanently, including those of other users.'];
