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

namespace Plakart\ContaoFilesRecycleBinBundle\Tests\RecycleBin;

use Contao\Image;
use Contao\System;
use Contao\TestCase\ContaoTestCase;
use Imagine\Gd\Imagine as GdImagine;
use Imagine\Image\Box;
use Imagine\Image\ImagineInterface;
use Imagine\Image\Palette\RGB;
use Imagine\Imagick\Imagine as ImagickImagine;
use PHPUnit\Framework\Attributes\DataProvider;
use Plakart\ContaoFilesRecycleBinBundle\RecycleBin\Preview;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Contracts\Translation\TranslatorInterface;

class PreviewTest extends ContaoTestCase
{
    private string $dir;

    private Filesystem $filesystem;

    protected function setUp(): void
    {
        parent::setUp();

        $this->filesystem = new Filesystem();
        $this->dir = sys_get_temp_dir().'/recycle-bin-preview-test-'.bin2hex(random_bytes(4));
        $this->filesystem->mkdir($this->dir);

        $GLOBALS['TL_MIME'] = [
            'jpg' => ['image/jpeg', 'image.svg'],
            'pdf' => ['application/pdf', 'iconPDF.svg'],
        ];
    }

    protected function tearDown(): void
    {
        $this->filesystem->remove($this->dir);
        unset($GLOBALS['TL_MIME']);

        parent::tearDown();
    }

    public function testCreatesAJpegThumbnailAtTwiceTheDisplaySize(): void
    {
        $imagine = $this->getImagine();
        $imagine->create(new Box(1600, 1000), (new RGB())->color('#3b82f6'))->save($this->dir.'/photo.jpg');

        $thumbnail = $this->createPreview($imagine)->createThumbnail($this->dir.'/photo.jpg', $this->dir.'/bin');

        $this->assertSame(['file' => 'thumbnail.jpg', 'width' => 100, 'height' => 63], $thumbnail);

        $size = $imagine->open($this->dir.'/bin/thumbnail.jpg')->getSize();

        $this->assertSame(200, $size->getWidth());
        $this->assertSame(125, $size->getHeight());
    }

    public function testKeepsPngForImagesWithTransparency(): void
    {
        $imagine = $this->getImagine();
        $imagine->create(new Box(400, 400), (new RGB())->color('#16a34a', 0))->save($this->dir.'/logo.png');

        $thumbnail = $this->createPreview($imagine)->createThumbnail($this->dir.'/logo.png', $this->dir.'/bin');

        $this->assertSame(['file' => 'thumbnail.png', 'width' => 75, 'height' => 75], $thumbnail);
        $this->assertFileExists($this->dir.'/bin/thumbnail.png');
    }

    public function testCopiesSmallSvgFiles(): void
    {
        $this->filesystem->dumpFile($this->dir.'/icon.svg', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"/>');
        $this->filesystem->dumpFile($this->dir.'/big.svg', '<svg xmlns="http://www.w3.org/2000/svg">'.str_repeat(' ', 70 * 1024).'</svg>');

        $preview = $this->createPreview();

        $this->assertSame(['file' => 'thumbnail.svg', 'width' => 75, 'height' => 75], $preview->createThumbnail($this->dir.'/icon.svg', $this->dir.'/bin'));
        $this->assertFileEquals($this->dir.'/icon.svg', $this->dir.'/bin/thumbnail.svg');
        $this->assertNull($preview->createThumbnail($this->dir.'/big.svg', $this->dir.'/bin2'));
    }

    #[DataProvider('svgSizeProvider')]
    public function testFitsSvgFilesIntoTheBox(string $attributes, int $width, int $height): void
    {
        $this->filesystem->dumpFile($this->dir.'/a.svg', '<svg xmlns="http://www.w3.org/2000/svg" '.$attributes.'/>');

        $thumbnail = $this->createPreview()->createThumbnail($this->dir.'/a.svg', $this->dir.'/bin');

        $this->assertSame([$width, $height], [$thumbnail['width'], $thumbnail['height']]);
    }

    public static function svgSizeProvider(): iterable
    {
        yield 'wide viewBox' => ['viewBox="0 0 400 100"', 100, 25];
        yield 'tall viewBox' => ['viewBox="0,0,50,100"', 38, 75];
        yield 'width and height' => ['width="300" height="150"', 100, 50];
        yield 'no dimensions' => ['', 75, 75];
    }

    public function testIgnoresFilesThatAreNoImages(): void
    {
        $this->filesystem->dumpFile($this->dir.'/doc.pdf', '%PDF');

        $imagine = $this->createMock(ImagineInterface::class);
        $imagine->expects($this->never())->method('open');

        $this->assertNull($this->createPreview($imagine)->createThumbnail($this->dir.'/doc.pdf', $this->dir.'/bin'));
    }

    public function testDoesNotThrowForBrokenImages(): void
    {
        $this->filesystem->dumpFile($this->dir.'/broken.jpg', 'no image');

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning');

        $this->assertNull($this->createPreview($this->getImagine(), $logger)->createThumbnail($this->dir.'/broken.jpg', $this->dir.'/bin'));
    }

    public function testRendersIconThumbnailAndDetails(): void
    {
        $this->filesystem->dumpFile($this->dir.'/thumbnail.jpg', 'jpeg-bytes');

        $html = $this->createPreview()->render(
            ['type' => 'file', 'path' => 'files/a&b.jpg', 'size' => 2048, 'thumbnail' => ['file' => 'thumbnail.jpg', 'width' => 100, 'height' => 63]],
            $this->dir,
        );

        $this->assertStringContainsString('<icon:image.svg>', $html);
        $this->assertStringContainsString('src="data:image/jpeg;base64,'.base64_encode('jpeg-bytes').'"', $html);
        $this->assertStringContainsString('width="100" height="63"', $html);
        $this->assertStringContainsString('<strong>files/a&amp;b.jpg</strong>', $html);
        $this->assertStringContainsString('MSC.filesRecycleBinPreviewFile:2048 B', $html);
    }

    public function testRendersWithoutThumbnailIfItIsMissing(): void
    {
        $html = $this->createPreview()->render(
            ['type' => 'file', 'path' => 'files/doc.pdf', 'size' => 4, 'thumbnail' => ['file' => 'thumbnail.jpg', 'width' => 1, 'height' => 1]],
            $this->dir,
        );

        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringContainsString('<icon:iconPDF.svg>', $html);
    }

    /**
     * @param array<string, mixed> $meta
     */
    #[DataProvider('iconProvider')]
    public function testUsesTheIconsOfTheFileManager(array $meta, string $icon, string $details): void
    {
        $html = $this->createPreview()->render($meta, $this->dir);

        $this->assertStringContainsString('<icon:'.$icon.'>', $html);
        $this->assertStringContainsString($details, $html);
    }

    public static function iconProvider(): iterable
    {
        yield 'protected folder' => [['type' => 'folder', 'path' => 'files/a', 'files' => 3, 'size' => 10], 'folderCP.svg', 'MSC.filesRecycleBinPreviewFolder:3|10 B'];
        yield 'public folder' => [['type' => 'folder', 'path' => 'files/a', 'public' => true, 'files' => 1, 'size' => 10], 'folderC.svg', 'MSC.filesRecycleBinPreviewFolderOne:1|10 B'];
        yield 'upper case extension' => [['type' => 'file', 'path' => 'files/A.JPG', 'size' => 1], 'image.svg', 'MSC.filesRecycleBinPreviewFile:1 B'];
        yield 'unknown extension' => [['type' => 'file', 'path' => 'files/a.xyz', 'size' => 1], 'plain.svg', 'MSC.filesRecycleBinPreviewFile:1 B'];
    }

    private function createPreview(ImagineInterface|null $imagine = null, LoggerInterface|null $logger = null): Preview
    {
        $image = $this->createAdapterStub(['getHtml']);
        $image->method('getHtml')->willReturnCallback(static fn (string $src): string => '<icon:'.$src.'>');

        $system = $this->createAdapterStub(['getReadableSize']);
        $system->method('getReadableSize')->willReturnCallback(static fn (int $size): string => $size.' B');

        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(static fn (string $id, array $parameters = []): string => $id.':'.implode('|', $parameters));

        return new Preview(
            $this->createContaoFrameworkStub([Image::class => $image, System::class => $system]),
            $translator,
            $imagine ?? $this->createStub(ImagineInterface::class),
            $logger ?? new NullLogger(),
        );
    }

    private function getImagine(): ImagineInterface
    {
        return \extension_loaded('imagick') ? new ImagickImagine() : new GdImagine();
    }
}
