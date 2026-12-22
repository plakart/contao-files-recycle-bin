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

namespace Plakart\ContaoFilesRecycleBinBundle\Tests\Cron;

use PHPUnit\Framework\TestCase;
use Plakart\ContaoFilesRecycleBinBundle\Cron\PurgeRecycleBinCron;
use Plakart\ContaoFilesRecycleBinBundle\RecycleBin\RecycleBin;

class PurgeRecycleBinCronTest extends TestCase
{
    public function testPurgesExpiredAndOrphanedEntries(): void
    {
        $recycleBin = $this->createMock(RecycleBin::class);
        $recycleBin->expects($this->once())->method('purge');

        (new PurgeRecycleBinCron($recycleBin))();
    }
}
