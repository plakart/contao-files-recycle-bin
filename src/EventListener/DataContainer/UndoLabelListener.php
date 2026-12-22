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

namespace Plakart\ContaoFilesRecycleBinBundle\EventListener\DataContainer;

use Contao\DataContainer;
use Plakart\ContaoFilesRecycleBinBundle\RecycleBin\RecycleBin;

/**
 * Decorates the core label callback of tl_undo
 * (contao.listener.data_container.undo.label) and replaces the stored preview of
 * recycle bin entries with one rendered at display time: file type icon,
 * thumbnail of images and details in the language of the viewer.
 *
 * The core listener returns a string in Contao 5.7 and a RecordLabel in Contao 6,
 * so the result is passed through unchanged.
 */
class UndoLabelListener
{
    /**
     * @param callable(array, string, DataContainer): mixed $inner
     */
    public function __construct(
        private readonly object $inner,
        private readonly RecycleBin $recycleBin,
    ) {
    }

    public function __invoke(array $row, string $label, DataContainer $dc): mixed
    {
        if ('tl_files' === ($row['fromTable'] ?? null) && null !== ($preview = $this->recycleBin->renderPreview((int) $row['id']))) {
            $row['preview'] = $preview;
        }

        return ($this->inner)($row, $label, $dc);
    }
}
