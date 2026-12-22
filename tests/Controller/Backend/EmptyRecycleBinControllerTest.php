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

namespace Plakart\ContaoFilesRecycleBinBundle\Tests\Controller\Backend;

use Contao\Message;
use Contao\System;
use Contao\TestCase\ContaoTestCase;
use Plakart\ContaoFilesRecycleBinBundle\Controller\Backend\EmptyRecycleBinController;
use Plakart\ContaoFilesRecycleBinBundle\RecycleBin\RecycleBin;
use Plakart\ContaoFilesRecycleBinBundle\Security\RecycleBinPermissions;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Contracts\Translation\TranslatorInterface;

class EmptyRecycleBinControllerTest extends ContaoTestCase
{
    public function testEmptiesTheRecycleBinAndRedirectsToTheSettings(): void
    {
        $recycleBin = $this->createMock(RecycleBin::class);
        $recycleBin->expects($this->once())->method('emptyBin')->willReturn(['entries' => 3, 'size' => 2048]);

        $message = $this->createAdapterMock(['addConfirmation']);
        $message->expects($this->once())->method('addConfirmation')->with('MSC.filesRecycleBinEmptied:3|2048 B');

        $response = $this->createController($recycleBin, true, $message)(new Request());

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame(303, $response->getStatusCode());
        $this->assertSame('/contao?do=settings', $response->getTargetUrl());
    }

    public function testUsesTheSingularMessageForOneEntry(): void
    {
        $recycleBin = $this->createStub(RecycleBin::class);
        $recycleBin->method('emptyBin')->willReturn(['entries' => 1, 'size' => 10]);

        $message = $this->createAdapterMock(['addConfirmation']);
        $message->expects($this->once())->method('addConfirmation')->with('MSC.filesRecycleBinEmptiedOne:1|10 B');

        $this->createController($recycleBin, true, $message)(new Request());
    }

    public function testRedirectsToTheRestoreModule(): void
    {
        $recycleBin = $this->createStub(RecycleBin::class);
        $recycleBin->method('emptyBin')->willReturn(['entries' => 0, 'size' => 0]);

        $controller = $this->createController($recycleBin, true, $this->createAdapterStub(['addConfirmation']));

        $this->assertSame('/contao?do=undo', $controller(new Request([], ['return' => 'undo']))->getTargetUrl());

        // Unknown modules fall back to the settings
        $this->assertSame('/contao?do=settings', $controller(new Request([], ['return' => 'https://example.com']))->getTargetUrl());
    }

    public function testDeniesAccessWithoutPermission(): void
    {
        $recycleBin = $this->createMock(RecycleBin::class);
        $recycleBin->expects($this->never())->method('emptyBin');

        $this->expectException(AccessDeniedException::class);

        $this->createController($recycleBin, false, $this->createAdapterStub(['addConfirmation']))(new Request());
    }

    private function createController(RecycleBin $recycleBin, bool $isGranted, mixed $message): EmptyRecycleBinController
    {
        $security = $this->createStub(Security::class);
        $security->method('isGranted')->willReturnCallback(static fn (string $attribute, mixed $subject = null): bool => RecycleBinPermissions::FIELD === $attribute && RecycleBinPermissions::EMPTY === $subject && $isGranted);

        $system = $this->createAdapterStub(['getReadableSize']);
        $system->method('getReadableSize')->willReturnCallback(static fn (int $size): string => $size.' B');

        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(static fn (string $id, array $parameters = []): string => $id.':'.implode('|', $parameters));

        $urlGenerator = $this->createStub(UrlGeneratorInterface::class);
        $urlGenerator->method('generate')->willReturnCallback(static fn (string $route, array $parameters = []): string => '/contao?'.http_build_query($parameters));

        return new EmptyRecycleBinController(
            $recycleBin,
            $this->createContaoFrameworkStub([Message::class => $message, System::class => $system]),
            $security,
            $translator,
            $urlGenerator,
        );
    }
}
