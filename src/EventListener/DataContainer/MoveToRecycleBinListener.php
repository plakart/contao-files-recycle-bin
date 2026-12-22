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

use Contao\Controller;
use Contao\CoreBundle\DependencyInjection\Attribute\AsCallback;
use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\DataContainer;
use Contao\Message;
use Contao\StringUtil;
use Contao\System;
use Plakart\ContaoFilesRecycleBinBundle\RecycleBin\RecycleBin;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * DC_Folder::delete() calls the ondelete_callback right before it removes the
 * resource. We move the resource into the recycle bin here; afterwards the core
 * finds nothing left to delete, syncs the DBAFS (removing the tl_files rows) and
 * writes its usual log entry.
 *
 * The very low priority makes sure that all other ondelete callbacks (e.g. ones
 * that still need the file) run before.
 */
#[AsCallback(table: 'tl_files', target: 'config.ondelete', priority: -1024)]
class MoveToRecycleBinListener
{
    public function __construct(
        private readonly RecycleBin $recycleBin,
        private readonly ContaoFramework $framework,
        private readonly TranslatorInterface $translator,
        #[Autowire(service: 'monolog.logger.contao.error')]
        private readonly LoggerInterface $logger,
    ) {
    }

    public function __invoke(string $source, DataContainer $dc): void
    {
        if (!$this->recycleBin->isEnabled()) {
            return;
        }

        try {
            $this->recycleBin->moveToBin($source);
        } catch (\RuntimeException $e) {
            $this->logger->error($e->getMessage(), ['exception' => $e]);

            // Never fall back to a permanent deletion: abort and show a message instead.
            // Redirecting also stops "delete all" before the next resource.
            $this->framework->getAdapter(Message::class)->addError($this->translator->trans(
                'MSC.filesRecycleBinMoveFailed',
                [StringUtil::specialchars($source)],
                'contao_default',
            ));

            $this->framework->getAdapter(Controller::class)->redirect($this->framework->getAdapter(System::class)->getReferer());
        }
    }
}
