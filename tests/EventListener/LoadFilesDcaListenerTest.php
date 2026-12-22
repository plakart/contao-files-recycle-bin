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

namespace Plakart\ContaoFilesRecycleBinBundle\Tests\EventListener;

use Contao\Controller;
use Contao\TestCase\ContaoTestCase;
use Plakart\ContaoFilesRecycleBinBundle\EventListener\LoadFilesDcaListener;

class LoadFilesDcaListenerTest extends ContaoTestCase
{
    public function testLoadsTheFilesDcaTogetherWithTlUndo(): void
    {
        $controller = $this->createAdapterMock(['loadDataContainer']);
        $controller->expects($this->once())->method('loadDataContainer')->with('tl_files');

        $listener = new LoadFilesDcaListener($this->createContaoFrameworkStub([Controller::class => $controller]));
        $listener('tl_undo');
        $listener('tl_content');
    }
}
