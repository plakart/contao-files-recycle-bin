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
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Empties the recycle bin. The button lives in the back end settings and submits
 * the settings form to this route (formaction), so the Contao request token of the
 * form is checked by the core RequestTokenListener.
 */
#[AsController]
#[Route('%contao.backend.route_prefix%/files-recycle-bin/empty', name: self::ROUTE, defaults: ['_scope' => 'backend'], methods: ['POST'])]
class EmptyRecycleBinController
{
    public const ROUTE = 'plakart_files_recycle_bin_empty';

    public function __construct(
        private readonly RecycleBin $recycleBin,
        private readonly ContaoFramework $framework,
        private readonly Security $security,
        private readonly TranslatorInterface $translator,
        private readonly UrlGeneratorInterface $urlGenerator,
    ) {
    }

    public function __invoke(): Response
    {
        // The recycle bin contains the deleted files of all users
        if (!$this->security->isGranted('ROLE_ADMIN')) {
            throw new AccessDeniedException('Only administrators can empty the recycle bin.');
        }

        $this->framework->initialize();

        $removed = $this->recycleBin->emptyBin();

        $this->framework->getAdapter(Message::class)->addConfirmation($this->translator->trans(
            'MSC.filesRecycleBinEmptied'.(1 === $removed['entries'] ? 'One' : ''),
            [$removed['entries'], $this->framework->getAdapter(System::class)->getReadableSize($removed['size'])],
            'contao_default',
        ));

        // 303, so Turbo follows the redirect of the form submission
        return new RedirectResponse($this->urlGenerator->generate('contao_backend', ['do' => 'settings']), Response::HTTP_SEE_OTHER);
    }
}
