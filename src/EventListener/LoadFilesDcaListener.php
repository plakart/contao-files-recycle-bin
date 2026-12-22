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

namespace Plakart\ContaoFilesRecycleBinBundle\EventListener;

use Contao\Controller;
use Contao\CoreBundle\DependencyInjection\Attribute\AsHook;
use Contao\CoreBundle\Framework\ContaoFramework;

/**
 * The core TableAccessVoter only checks the field permissions of a table if its
 * DCA is loaded. In the "Restore" list it is not, so the voter denies the
 * CreateAction for non-admins and the undo button of tl_files entries is
 * disabled. Loading the tl_files DCA together with tl_undo fixes this.
 */
#[AsHook('loadDataContainer')]
class LoadFilesDcaListener
{
    public function __construct(private readonly ContaoFramework $framework)
    {
    }

    public function __invoke(string $table): void
    {
        if ('tl_undo' !== $table) {
            return;
        }

        $this->framework->getAdapter(Controller::class)->loadDataContainer('tl_files');
    }
}
