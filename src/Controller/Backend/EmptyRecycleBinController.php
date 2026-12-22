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

namespace Plakart\ContaoFilesRecycleBinBundle\Controller\Backend;

use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\Message;
use Contao\System;
use Plakart\ContaoFilesRecycleBinBundle\RecycleBin\RecycleBin;
use Plakart\ContaoFilesRecycleBinBundle\Security\RecycleBinPermissions;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Empties the recycle bin. Called by the button in the back end settings (submits
 * the settings form via formaction) and by the global operation in the "Restore"
 * module (own form). Both send the Contao request token, which the core
 * RequestTokenListener checks.
 */
#[AsController]
#[Route('%contao.backend.route_prefix%/files-recycle-bin/empty', name: self::ROUTE, defaults: ['_scope' => 'backend'], methods: ['POST'])]
class EmptyRecycleBinController
{
    public const ROUTE = 'plakart_files_recycle_bin_empty';

    /**
     * Back end modules to return to (request parameter "return").
     */
    private const RETURN_MODULES = ['settings', 'undo'];

    public function __construct(
        private readonly RecycleBin $recycleBin,
        private readonly ContaoFramework $framework,
        private readonly Security $security,
        private readonly TranslatorInterface $translator,
        private readonly UrlGeneratorInterface $urlGenerator,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        // The recycle bin contains the deleted files of all users: administrators or
        // users with the "empty" permission only
        if (!$this->security->isGranted(RecycleBinPermissions::FIELD, RecycleBinPermissions::EMPTY)) {
            throw new AccessDeniedException('Not allowed to empty the recycle bin.');
        }

        $this->framework->initialize();

        $removed = $this->recycleBin->emptyBin();

        $this->framework->getAdapter(Message::class)->addConfirmation($this->translator->trans(
            'MSC.filesRecycleBinEmptied'.(1 === $removed['entries'] ? 'One' : ''),
            [$removed['entries'], $this->framework->getAdapter(System::class)->getReadableSize($removed['size'])],
            'contao_default',
        ));

        // 303, so Turbo follows the redirect of the form submission
        $module = $request->request->get('return');

        if (!\in_array($module, self::RETURN_MODULES, true)) {
            $module = 'settings';
        }

        return new RedirectResponse($this->urlGenerator->generate('contao_backend', ['do' => $module]), Response::HTTP_SEE_OTHER);
    }
}
