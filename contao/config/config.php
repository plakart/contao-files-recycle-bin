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

// Defaults: enabled, no size limit (in MB), 30 days retention like the core
// "undoPeriod". Contao includes
// system/config/localconfig.php again after all config.php files, so values
// saved in the back end settings take precedence.
$GLOBALS['TL_CONFIG']['filesRecycleBin'] = true;
$GLOBALS['TL_CONFIG']['filesRecycleBinMaxSize'] = 0;
$GLOBALS['TL_CONFIG']['filesRecycleBinPeriod'] = 30;

// Permission field of tl_user/tl_user_group, merged from the user groups
$GLOBALS['TL_PERMISSIONS'][] = 'filesRecycleBinPermissions';
