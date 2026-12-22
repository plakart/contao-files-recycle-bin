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

use Contao\Controller;
use Contao\DataContainer;
use Contao\Message;
use Contao\System;
use Contao\TestCase\ContaoTestCase;
use Plakart\ContaoFilesRecycleBinBundle\EventListener\DataContainer\MoveToRecycleBinListener;
use Plakart\ContaoFilesRecycleBinBundle\RecycleBin\RecycleBin;
use Psr\Log\NullLogger;
use Symfony\Contracts\Translation\TranslatorInterface;

class MoveToRecycleBinListenerTest extends ContaoTestCase
{
    public function testDoesNothingIfDisabled(): void
    {
        $recycleBin = $this->createMock(RecycleBin::class);
        $recycleBin->method('isEnabled')->willReturn(false);
        $recycleBin->expects($this->never())->method('moveToBin');

        $listener = new MoveToRecycleBinListener($recycleBin, $this->createContaoFrameworkStub(), $this->createStub(TranslatorInterface::class), new NullLogger());
        $listener('files/foo.txt', $this->createStub(DataContainer::class));
    }

    public function testMovesTheResourceToTheRecycleBin(): void
    {
        $recycleBin = $this->createMock(RecycleBin::class);
        $recycleBin->method('isEnabled')->willReturn(true);
        $recycleBin->expects($this->once())->method('moveToBin')->with('files/foo.txt')->willReturn(42);

        $controller = $this->createAdapterMock(['redirect']);
        $controller->expects($this->never())->method('redirect');

        $listener = new MoveToRecycleBinListener($recycleBin, $this->createContaoFrameworkStub([Controller::class => $controller]), $this->createStub(TranslatorInterface::class), new NullLogger());
        $listener('files/foo.txt', $this->createStub(DataContainer::class));
    }

    public function testAbortsTheDeletionIfMovingFails(): void
    {
        $recycleBin = $this->createStub(RecycleBin::class);
        $recycleBin->method('isEnabled')->willReturn(true);
        $recycleBin->method('moveToBin')->willThrowException(new \RuntimeException('Disk full'));

        $message = $this->createAdapterMock(['addError']);
        $message->expects($this->once())->method('addError')->with('MSC.filesRecycleBinMoveFailed:files/foo.txt');

        $system = $this->createAdapterStub(['getReferer']);
        $system->method('getReferer')->willReturn('/contao?do=files');

        // Controller::redirect() throws a RedirectResponseException, which stops DC_Folder::delete()
        $controller = $this->createAdapterMock(['redirect']);
        $controller->expects($this->once())->method('redirect')->with('/contao?do=files');

        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(static fn (string $id, array $parameters = []): string => $id.':'.implode('|', $parameters));

        $framework = $this->createContaoFrameworkStub([Message::class => $message, System::class => $system, Controller::class => $controller]);

        $listener = new MoveToRecycleBinListener($recycleBin, $framework, $translator, new NullLogger());
        $listener('files/foo.txt', $this->createStub(DataContainer::class));
    }
}
