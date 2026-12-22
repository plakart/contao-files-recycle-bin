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

namespace Plakart\ContaoFilesRecycleBinBundle\Security;

use Contao\CoreBundle\Security\ContaoCorePermissions;
use Contao\CoreBundle\Security\DataContainer\CreateAction;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\CacheableVoterInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;

/**
 * Restoring a tl_files record checks a CreateAction with the full original row
 * (UndoOperationListener for the button, RecycleBin::restoreRow() on submit).
 * The core only checks the module access for tl_files, file mounts and file
 * operation permissions are enforced by DC_Folder itself. This voter adds them:
 * the user must be allowed to upload files (fop "f1") and the original path must
 * be inside the user's file mounts.
 *
 * DC_Folder never passes a "uuid" in its CreateAction, so this voter only
 * affects restore operations.
 */
class RestoreFilesVoter implements CacheableVoterInterface
{
    public function __construct(private readonly AccessDecisionManagerInterface $accessDecisionManager)
    {
    }

    public function supportsAttribute(string $attribute): bool
    {
        return ContaoCorePermissions::DC_PREFIX.'tl_files' === $attribute;
    }

    public function supportsType(string $subjectType): bool
    {
        return CreateAction::class === $subjectType;
    }

    public function vote(TokenInterface $token, mixed $subject, array $attributes, Vote|null $vote = null): int
    {
        if (!$subject instanceof CreateAction || !array_filter($attributes, $this->supportsAttribute(...))) {
            return self::ACCESS_ABSTAIN;
        }

        $new = $subject->getNew() ?? [];

        if (!isset($new['uuid'], $new['path']) || !\is_string($new['path'])) {
            return self::ACCESS_ABSTAIN;
        }

        if (
            !$this->accessDecisionManager->decide($token, [ContaoCorePermissions::USER_CAN_UPLOAD_FILES])
            || !$this->accessDecisionManager->decide($token, [ContaoCorePermissions::USER_CAN_ACCESS_PATH], $new['path'])
        ) {
            return self::ACCESS_DENIED;
        }

        // Do not grant: other voters (e.g. module access) still have to agree
        return self::ACCESS_ABSTAIN;
    }
}
