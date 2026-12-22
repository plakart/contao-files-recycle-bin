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

use Contao\DataContainer;
use Contao\System;
use Contao\TestCase\ContaoTestCase;
use Plakart\ContaoFilesRecycleBinBundle\EventListener\DataContainer\RecycleBinUsageListener;
use Plakart\ContaoFilesRecycleBinBundle\RecycleBin\RecycleBin;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class RecycleBinUsageListenerTest extends ContaoTestCase
{
    public function testShowsTheUsageAndTheEmptyButton(): void
    {
        $html = $this->createListener(['entries' => 2, 'size' => 1024])($this->createStub(DataContainer::class));

        $this->assertStringContainsString('<h3>tl_settings.filesRecycleBinUsage.0:</h3>', $html);
        $this->assertStringContainsString('MSC.filesRecycleBinUsage:2|1024 B', $html);
        $this->assertStringContainsString('formaction="/contao/files-recycle-bin/empty"', $html);
        $this->assertStringContainsString('formnovalidate', $html);
        $this->assertStringContainsString('data-confirm="MSC.filesRecycleBinEmptyConfirm:"', $html);
    }

    public function testHidesTheButtonWithoutPermission(): void
    {
        $html = $this->createListener(['entries' => 2, 'size' => 1024], false)($this->createStub(DataContainer::class));

        $this->assertStringContainsString('MSC.filesRecycleBinUsage:2|1024 B', $html);
        $this->assertStringNotContainsString('<button', $html);
    }

    public function testUsesTheSingularForOneEntry(): void
    {
        $html = $this->createListener(['entries' => 1, 'size' => 10])($this->createStub(DataContainer::class));

        $this->assertStringContainsString('MSC.filesRecycleBinUsageOne:1|10 B', $html);
    }

    public function testHidesTheButtonIfTheRecycleBinIsEmpty(): void
    {
        $html = $this->createListener(['entries' => 0, 'size' => 0])($this->createStub(DataContainer::class));

        $this->assertStringContainsString('MSC.filesRecycleBinUsage:0|0 B', $html);
        $this->assertStringNotContainsString('<button', $html);
    }

    /**
     * @param array{entries: int, size: int} $usage
     */
    private function createListener(array $usage, bool $isGranted = true): RecycleBinUsageListener
    {
        $recycleBin = $this->createStub(RecycleBin::class);
        $recycleBin->method('getUsage')->willReturn($usage);

        $system = $this->createAdapterStub(['getReadableSize']);
        $system->method('getReadableSize')->willReturnCallback(static fn (int $size): string => $size.' B');

        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(static fn (string $id, array $parameters = []): string => $id.':'.implode('|', $parameters));

        $urlGenerator = $this->createStub(UrlGeneratorInterface::class);
        $urlGenerator->method('generate')->willReturn('/contao/files-recycle-bin/empty');

        $security = $this->createStub(Security::class);
        $security->method('isGranted')->willReturn($isGranted);

        return new RecycleBinUsageListener($recycleBin, $this->createContaoFrameworkStub([System::class => $system]), $translator, $urlGenerator, $security);
    }
}
