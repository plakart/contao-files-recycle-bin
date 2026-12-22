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

namespace Plakart\ContaoFilesRecycleBinBundle\Security;

/**
 * Permissions of the tl_user/tl_user_group field "filesRecycleBinPermissions"
 * (registered in $GLOBALS['TL_PERMISSIONS'], so the values of the groups are
 * merged). Check them with the core BackendAccessVoter, which always grants
 * administrators:
 *
 *     $security->isGranted(RecycleBinPermissions::FIELD, RecycleBinPermissions::EMPTY)
 */
final class RecycleBinPermissions
{
    public const FIELD = 'contao_user.filesRecycleBinPermissions';

    /**
     * Empty the recycle bin (removes the entries of all users).
     */
    public const EMPTY = 'empty';
}
