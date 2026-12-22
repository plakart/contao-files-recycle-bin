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

use Contao\CoreBundle\Csrf\ContaoCsrfTokenManager;
use Contao\CoreBundle\DataContainer\DataContainerOperation;
use Contao\Image;
use Contao\System;
use Contao\TestCase\ContaoTestCase;
use Plakart\ContaoFilesRecycleBinBundle\EventListener\DataContainer\EmptyRecycleBinOperationListener;
use Plakart\ContaoFilesRecycleBinBundle\RecycleBin\RecycleBin;
use Plakart\ContaoFilesRecycleBinBundle\Security\RecycleBinPermissions;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class EmptyRecycleBinOperationListenerTest extends ContaoTestCase
{
    public function testRendersAPostFormWithRequestToken(): void
    {
        $operation = $this->createMock(DataContainerOperation::class);
        $operation
            ->expects($this->once())
            ->method('setHtml')
            ->with($this->callback(function (string $html): bool {
                $this->assertStringContainsString('<form action="/contao/files-recycle-bin/empty" method="POST">', $html);
                $this->assertStringContainsString('name="REQUEST_TOKEN" value="token"', $html);
                $this->assertStringContainsString('name="return" value="undo"', $html);
                $this->assertStringContainsString('data-confirm="MSC.filesRecycleBinEmptyConfirm:"', $html);
                $this->assertStringContainsString('title="MSC.filesRecycleBinUsage:2|1024 B"', $html);
                $this->assertStringContainsString('<img src="delete.svg"> MSC.filesRecycleBinEmpty: (1024 B)</button>', $html);

                return true;
            }))
        ;

        $this->createListener(['entries' => 2, 'size' => 1024], true)($operation);
    }

    public function testHidesTheOperationWithoutPermission(): void
    {
        $recycleBin = $this->createMock(RecycleBin::class);
        $recycleBin->expects($this->never())->method('getUsage');

        $operation = $this->createMock(DataContainerOperation::class);
        $operation->expects($this->once())->method('setHtml')->with('');

        $this->createListener(['entries' => 2, 'size' => 1024], false, $recycleBin)($operation);
    }

    public function testHidesTheOperationIfTheRecycleBinIsEmpty(): void
    {
        $operation = $this->createMock(DataContainerOperation::class);
        $operation->expects($this->once())->method('setHtml')->with('');

        $this->createListener(['entries' => 0, 'size' => 0], true)($operation);
    }

    /**
     * @param array{entries: int, size: int} $usage
     */
    private function createListener(array $usage, bool $isGranted, RecycleBin|null $recycleBin = null): EmptyRecycleBinOperationListener
    {
        if (!$recycleBin) {
            $recycleBin = $this->createStub(RecycleBin::class);
            $recycleBin->method('getUsage')->willReturn($usage);
        }

        $security = $this->createStub(Security::class);
        $security->method('isGranted')->willReturnCallback(static fn (string $attribute, mixed $subject = null): bool => RecycleBinPermissions::FIELD === $attribute && RecycleBinPermissions::EMPTY === $subject && $isGranted);

        $system = $this->createAdapterStub(['getReadableSize']);
        $system->method('getReadableSize')->willReturnCallback(static fn (int $size): string => $size.' B');

        $image = $this->createAdapterStub(['getHtml']);
        $image->method('getHtml')->willReturnCallback(static fn (string $src): string => '<img src="'.$src.'">');

        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(static fn (string $id, array $parameters = []): string => $id.':'.implode('|', $parameters));

        $urlGenerator = $this->createStub(UrlGeneratorInterface::class);
        $urlGenerator->method('generate')->willReturn('/contao/files-recycle-bin/empty');

        $tokenManager = $this->createStub(ContaoCsrfTokenManager::class);
        $tokenManager->method('getDefaultTokenValue')->willReturn('token');

        return new EmptyRecycleBinOperationListener(
            $recycleBin,
            $this->createContaoFrameworkStub([System::class => $system, Image::class => $image]),
            $security,
            $translator,
            $urlGenerator,
            $tokenManager,
        );
    }
}
