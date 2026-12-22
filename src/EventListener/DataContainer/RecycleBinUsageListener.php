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

use Contao\CoreBundle\DependencyInjection\Attribute\AsCallback;
use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\DataContainer;
use Contao\StringUtil;
use Contao\System;
use Plakart\ContaoFilesRecycleBinBundle\Controller\Backend\EmptyRecycleBinController;
use Plakart\ContaoFilesRecycleBinBundle\RecycleBin\RecycleBin;
use Plakart\ContaoFilesRecycleBinBundle\Security\RecycleBinPermissions;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Shows the used disk space of the recycle bin in the back end settings, with a
 * button to empty it.
 */
#[AsCallback(table: 'tl_settings', target: 'fields.filesRecycleBinUsage.input_field')]
class RecycleBinUsageListener
{
    public function __construct(
        private readonly RecycleBin $recycleBin,
        private readonly ContaoFramework $framework,
        private readonly TranslatorInterface $translator,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly Security $security,
    ) {
    }

    public function __invoke(DataContainer $dc): string
    {
        $usage = $this->recycleBin->getUsage();
        $size = $this->framework->getAdapter(System::class)->getReadableSize($usage['size']);

        $button = '';

        if ($usage['entries'] > 0 && $this->security->isGranted(RecycleBinPermissions::FIELD, RecycleBinPermissions::EMPTY)) {
            // Submits the settings form (and its request token) to the controller;
            // formnovalidate skips the validation of the settings fields
            $button = \sprintf(
                ' <button type="submit" name="return" value="settings" class="tl_submit" formaction="%s" formmethod="post" formnovalidate onclick="return confirm(this.dataset.confirm)" data-confirm="%s">%s</button>',
                StringUtil::specialchars($this->urlGenerator->generate(EmptyRecycleBinController::ROUTE)),
                StringUtil::specialchars($this->trans('MSC.filesRecycleBinEmptyConfirm')),
                StringUtil::specialchars($this->trans('MSC.filesRecycleBinEmpty')),
            );
        }

        return \sprintf(
            '<div class="widget clr"><h3>%s</h3><p style="display:flex;gap:12px;align-items:center;margin:4px 0">%s%s</p><p class="tl_help tl_tip">%s</p></div>',
            StringUtil::specialchars($this->trans('tl_settings.filesRecycleBinUsage.0')),
            StringUtil::specialchars($this->trans('MSC.filesRecycleBinUsage'.(1 === $usage['entries'] ? 'One' : ''), [$usage['entries'], $size])),
            $button,
            StringUtil::specialchars($this->trans('tl_settings.filesRecycleBinUsage.1')),
        );
    }

    private function trans(string $id, array $parameters = []): string
    {
        return $this->translator->trans($id, $parameters, str_starts_with($id, 'tl_settings.') ? 'contao_tl_settings' : 'contao_default');
    }
}
