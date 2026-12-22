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

namespace Plakart\ContaoFilesRecycleBinBundle\Cron;

use Contao\CoreBundle\DependencyInjection\Attribute\AsCronJob;
use Plakart\ContaoFilesRecycleBinBundle\RecycleBin\RecycleBin;

/**
 * Removes entries older than the retention period of the recycle bin and entries
 * whose tl_undo record has been purged by the core after the "undoPeriod"
 * (PurgeExpiredDataCron).
 */
#[AsCronJob('hourly')]
class PurgeRecycleBinCron
{
    public function __construct(private readonly RecycleBin $recycleBin)
    {
    }

    public function __invoke(): void
    {
        $this->recycleBin->purge();
    }
}
