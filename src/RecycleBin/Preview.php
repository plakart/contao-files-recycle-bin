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

namespace Plakart\ContaoFilesRecycleBinBundle\RecycleBin;

use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\Image;
use Contao\StringUtil;
use Contao\System;
use Imagine\Filter\Basic\Autorotate;
use Imagine\Image\Box;
use Imagine\Image\ImageInterface;
use Imagine\Image\ImagineInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Filesystem\Path;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Creates the thumbnail of a deleted image and renders the preview shown in the
 * "Restore" module.
 *
 * The thumbnail is stored next to the meta.json file and embedded as data URI at
 * render time: the recycle bin is not public, and nothing of a deleted image
 * should end up in assets/images.
 */
class Preview
{
    public const THUMBNAIL_NAME = 'thumbnail';

    /**
     * Display size in the list; the thumbnail is created at twice the size for
     * high-density screens.
     */
    private const WIDTH = 100;

    private const HEIGHT = 75;

    private const RASTER_EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif'];

    /**
     * SVG files are embedded as they are, so only small ones.
     */
    private const MAX_SVG_SIZE = 64 * 1024;

    private readonly Filesystem $filesystem;

    public function __construct(
        private readonly ContaoFramework $framework,
        private readonly TranslatorInterface $translator,
        private readonly ImagineInterface $imagine,
        private readonly LoggerInterface $logger,
    ) {
        $this->filesystem = new Filesystem();
    }

    /**
     * Creates a thumbnail of an image in $targetDir.
     *
     * Never throws: a missing preview must not prevent the deletion.
     *
     * @return array{file: string, width: int, height: int}|null Display size, null if the file is no (supported) image
     */
    public function createThumbnail(string $sourcePath, string $targetDir): array|null
    {
        $extension = strtolower(Path::getExtension($sourcePath));

        try {
            if ('svg' === $extension) {
                return $this->copySvg($sourcePath, $targetDir);
            }

            if (\in_array($extension, self::RASTER_EXTENSIONS, true)) {
                return $this->createRasterThumbnail($sourcePath, $targetDir, $extension);
            }
        } catch (\Throwable $e) {
            $this->logger->warning(\sprintf('Could not create a recycle bin thumbnail of "%s": %s', $sourcePath, $e->getMessage()));
        }

        return null;
    }

    /**
     * Renders the preview HTML of a recycle bin entry. It passes the HTML sanitizer
     * of the undo label (allowed tags/attributes of the back end settings).
     *
     * @param array<string, mixed> $meta
     */
    public function render(array $meta, string $binDir): string
    {
        $isFolder = 'folder' === ($meta['type'] ?? null);
        $image = $this->framework->getAdapter(Image::class);
        $system = $this->framework->getAdapter(System::class);

        $icon = $image->getHtml($this->getIcon($meta), '');

        $files = (int) ($meta['files'] ?? 0);

        $details = $isFolder
            ? $this->translator->trans(1 === $files ? 'MSC.filesRecycleBinPreviewFolderOne' : 'MSC.filesRecycleBinPreviewFolder', [$files, $system->getReadableSize((int) ($meta['size'] ?? 0))], 'contao_default')
            : $this->translator->trans('MSC.filesRecycleBinPreviewFile', [$system->getReadableSize((int) ($meta['size'] ?? 0))], 'contao_default');

        $thumbnail = '';

        if (\is_array($meta['thumbnail'] ?? null) && null !== ($dataUri = $this->getDataUri(Path::join($binDir, (string) $meta['thumbnail']['file'])))) {
            // Fixed box, so the details of all entries are aligned
            $thumbnail = \sprintf(
                '<span style="display:flex;flex:none;width:%2$dpx;height:%3$dpx;align-items:center;justify-content:center"><img src="%1$s" width="%4$d" height="%5$d" alt="" style="display:block;width:%4$dpx;height:%5$dpx;max-width:none;object-fit:contain;border-radius:3px;background:#fff"></span>',
                $dataUri,
                self::WIDTH,
                self::HEIGHT,
                (int) $meta['thumbnail']['width'],
                (int) $meta['thumbnail']['height'],
            );
        }

        return \sprintf(
            '<div style="display:flex;gap:12px;align-items:center">%s<div><p style="margin:0">%s <strong>%s</strong></p><p style="margin:4px 0 0">%s</p></div></div>',
            $thumbnail,
            $icon,
            StringUtil::specialchars((string) ($meta['path'] ?? '')),
            StringUtil::specialchars($details),
        );
    }

    /**
     * Same icons as the file manager (see DC_Folder and File::getIcon()).
     *
     * @param array<string, mixed> $meta
     */
    private function getIcon(array $meta): string
    {
        if ('folder' === ($meta['type'] ?? null)) {
            return ($meta['public'] ?? false) ? 'folderC.svg' : 'folderCP.svg';
        }

        $extension = strtolower(Path::getExtension((string) ($meta['path'] ?? '')));

        return $GLOBALS['TL_MIME'][$extension][1] ?? 'plain.svg';
    }

    /**
     * @return array{file: string, width: int, height: int}
     */
    private function createRasterThumbnail(string $sourcePath, string $targetDir, string $extension): array
    {
        // Keep transparency, use JPEG for everything else
        $format = \in_array($extension, ['jpg', 'jpeg'], true) ? 'jpg' : 'png';
        $file = self::THUMBNAIL_NAME.'.'.$format;

        // Apply the EXIF orientation (photos taken with a phone)
        $image = (new Autorotate())->apply($this->imagine->open($sourcePath));

        $thumbnail = $image
            ->thumbnail(new Box(self::WIDTH * 2, self::HEIGHT * 2), ImageInterface::THUMBNAIL_INSET)
        ;

        $this->filesystem->mkdir($targetDir);
        $thumbnail->save(Path::join($targetDir, $file), ['jpeg_quality' => 80, 'png_compression_level' => 9]);

        $size = $thumbnail->getSize();

        return [
            'file' => $file,
            'width' => max(1, (int) round($size->getWidth() / 2)),
            'height' => max(1, (int) round($size->getHeight() / 2)),
        ];
    }

    /**
     * @return array{file: string, width: int, height: int}|null
     */
    private function copySvg(string $sourcePath, string $targetDir): array|null
    {
        if (filesize($sourcePath) > self::MAX_SVG_SIZE) {
            return null;
        }

        $file = self::THUMBNAIL_NAME.'.svg';
        $this->filesystem->copy($sourcePath, Path::join($targetDir, $file));

        [$width, $height] = $this->fitIntoBox($this->getSvgRatio($sourcePath));

        return ['file' => $file, 'width' => $width, 'height' => $height];
    }

    /**
     * Aspect ratio (width / height) from the viewBox or the width/height attributes,
     * 1 if it cannot be determined.
     */
    private function getSvgRatio(string $path): float
    {
        $previous = libxml_use_internal_errors(true);
        $svg = simplexml_load_string((string) file_get_contents($path), options: LIBXML_NONET);
        libxml_use_internal_errors($previous);

        if (false === $svg) {
            return 1.0;
        }

        $viewBox = preg_split('/[\s,]+/', trim((string) ($svg['viewBox'] ?? '')));

        if (4 === \count($viewBox) && (float) $viewBox[2] > 0 && (float) $viewBox[3] > 0) {
            return (float) $viewBox[2] / (float) $viewBox[3];
        }

        $width = (float) ($svg['width'] ?? 0);
        $height = (float) ($svg['height'] ?? 0);

        return $width > 0 && $height > 0 ? $width / $height : 1.0;
    }

    /**
     * @return array{int, int}
     */
    private function fitIntoBox(float $ratio): array
    {
        if ($ratio >= self::WIDTH / self::HEIGHT) {
            return [self::WIDTH, max(1, (int) round(self::WIDTH / $ratio))];
        }

        return [max(1, (int) round(self::HEIGHT * $ratio)), self::HEIGHT];
    }

    private function getDataUri(string $path): string|null
    {
        if (!is_file($path)) {
            return null;
        }

        $mime = match (strtolower(Path::getExtension($path))) {
            'jpg' => 'image/jpeg',
            'png' => 'image/png',
            'svg' => 'image/svg+xml',
            default => null,
        };

        if (null === $mime) {
            return null;
        }

        return 'data:'.$mime.';base64,'.base64_encode((string) file_get_contents($path));
    }
}
