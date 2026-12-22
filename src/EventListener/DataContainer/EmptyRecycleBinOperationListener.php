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

use Contao\CoreBundle\Csrf\ContaoCsrfTokenManager;
use Contao\CoreBundle\DataContainer\DataContainerOperation;
use Contao\CoreBundle\DependencyInjection\Attribute\AsCallback;
use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\Image;
use Contao\StringUtil;
use Contao\System;
use Plakart\ContaoFilesRecycleBinBundle\Controller\Backend\EmptyRecycleBinController;
use Plakart\ContaoFilesRecycleBinBundle\RecycleBin\RecycleBin;
use Plakart\ContaoFilesRecycleBinBundle\Security\RecycleBinPermissions;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Global operation "Empty recycle bin" in the "Restore" module, for users who
 * may empty it (administrators or the "empty" permission). Generic global
 * operations are always GET links, so the operation renders its own POST form
 * like the core ones (see backend/data_container/operations.html.twig).
 */
#[AsCallback(table: 'tl_undo', target: 'list.global_operations.filesRecycleBinEmpty.button')]
class EmptyRecycleBinOperationListener
{
    public function __construct(
        private readonly RecycleBin $recycleBin,
        private readonly ContaoFramework $framework,
        private readonly Security $security,
        private readonly TranslatorInterface $translator,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly ContaoCsrfTokenManager $tokenManager,
    ) {
    }

    public function __invoke(DataContainerOperation $operation): void
    {
        if (!$this->security->isGranted(RecycleBinPermissions::FIELD, RecycleBinPermissions::EMPTY)) {
            $operation->setHtml('');

            return;
        }

        $usage = $this->recycleBin->getUsage();

        if (0 === $usage['entries']) {
            $operation->setHtml('');

            return;
        }

        $label = $this->translator->trans('MSC.filesRecycleBinEmpty', [], 'contao_default');
        $size = $this->framework->getAdapter(System::class)->getReadableSize($usage['size']);
        $title = $this->translator->trans('MSC.filesRecycleBinUsage'.(1 === $usage['entries'] ? 'One' : ''), [$usage['entries'], $size], 'contao_default');

        $operation->setHtml(\sprintf(
            '<form action="%s" method="POST"><input type="hidden" name="REQUEST_TOKEN" value="%s"><input type="hidden" name="return" value="undo"><button type="submit" class="filesRecycleBinEmpty" title="%s" data-confirm="%s" onclick="return confirm(this.dataset.confirm)">%s %s</button></form>',
            StringUtil::specialchars($this->urlGenerator->generate(EmptyRecycleBinController::ROUTE)),
            StringUtil::specialchars($this->tokenManager->getDefaultTokenValue()),
            StringUtil::specialchars($title),
            StringUtil::specialchars($this->translator->trans('MSC.filesRecycleBinEmptyConfirm', [], 'contao_default')),
            $this->framework->getAdapter(Image::class)->getHtml('delete.svg', ''),
            StringUtil::specialchars($label.' ('.$size.')'),
        ));
    }
}
