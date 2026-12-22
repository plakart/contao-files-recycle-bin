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

use Contao\CoreBundle\DataContainer\PaletteManipulator;

// Own legend after "Files" in the back end settings
PaletteManipulator::create()
    ->addLegend('files_recycle_bin_legend', 'files_legend', PaletteManipulator::POSITION_AFTER)
    ->addField(['filesRecycleBin', 'filesRecycleBinMaxSize', 'filesRecycleBinPeriod', 'filesRecycleBinUsage'], 'files_recycle_bin_legend', PaletteManipulator::POSITION_APPEND)
    ->applyToPalette('default', 'tl_settings')
;

$GLOBALS['TL_DCA']['tl_settings']['fields']['filesRecycleBin'] = [
    'inputType' => 'checkbox',
    'eval' => ['tl_class' => 'w50 clr m12'],
];

// In megabytes, 0 = unlimited
$GLOBALS['TL_DCA']['tl_settings']['fields']['filesRecycleBinMaxSize'] = [
    'inputType' => 'text',
    'eval' => ['rgxp' => 'natural', 'nospace' => true, 'tl_class' => 'w50 clr'],
];

// In days, 0 = only the core "undoPeriod" applies
$GLOBALS['TL_DCA']['tl_settings']['fields']['filesRecycleBinPeriod'] = [
    'inputType' => 'text',
    'eval' => ['rgxp' => 'natural', 'nospace' => true, 'tl_class' => 'w50'],
];

// Display only, rendered by RecycleBinUsageListener
$GLOBALS['TL_DCA']['tl_settings']['fields']['filesRecycleBinUsage'] = [];
