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

namespace Plakart\ContaoFilesRecycleBinBundle\Tests\Security;

use Contao\CoreBundle\Security\ContaoCorePermissions;
use Contao\CoreBundle\Security\DataContainer\CreateAction;
use Contao\CoreBundle\Security\DataContainer\UpdateAction;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Plakart\ContaoFilesRecycleBinBundle\Security\RestoreFilesVoter;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

class RestoreFilesVoterTest extends TestCase
{
    public function testSupportsOnlyCreateActionsOnTlFiles(): void
    {
        $voter = new RestoreFilesVoter($this->createStub(AccessDecisionManagerInterface::class));

        $this->assertTrue($voter->supportsAttribute('contao_dc.tl_files'));
        $this->assertFalse($voter->supportsAttribute('contao_dc.tl_content'));
        $this->assertTrue($voter->supportsType(CreateAction::class));
        $this->assertFalse($voter->supportsType(UpdateAction::class));
    }

    public function testAbstainsForCreateActionsOfTheFileManager(): void
    {
        $decisionManager = $this->createMock(AccessDecisionManagerInterface::class);
        $decisionManager->expects($this->never())->method('decide');

        $voter = new RestoreFilesVoter($decisionManager);

        // DC_Folder never passes a UUID
        $action = new CreateAction('tl_files', ['id' => 'files/foo.txt', 'pid' => 'files']);

        $this->assertSame(VoterInterface::ACCESS_ABSTAIN, $voter->vote($this->createStub(TokenInterface::class), $action, ['contao_dc.tl_files']));
    }

    public function testAbstainsForOtherAttributes(): void
    {
        $voter = new RestoreFilesVoter($this->createStub(AccessDecisionManagerInterface::class));
        $action = new CreateAction('tl_content', ['uuid' => 'x', 'path' => 'files/foo.txt']);

        $this->assertSame(VoterInterface::ACCESS_ABSTAIN, $voter->vote($this->createStub(TokenInterface::class), $action, ['contao_dc.tl_content']));
    }

    #[DataProvider('permissionProvider')]
    public function testChecksUploadPermissionAndFileMounts(bool $canUpload, bool $canAccessPath, int $expected): void
    {
        $token = $this->createStub(TokenInterface::class);

        $decisionManager = $this->createStub(AccessDecisionManagerInterface::class);

        $decisionManager
            ->method('decide')
            ->willReturnCallback(static function (TokenInterface $t, array $attributes, mixed $object = null) use ($canUpload, $canAccessPath): bool {
                return match ($attributes[0]) {
                    ContaoCorePermissions::USER_CAN_UPLOAD_FILES => $canUpload,
                    ContaoCorePermissions::USER_CAN_ACCESS_PATH => $canAccessPath && 'files/editor/foo.txt' === $object,
                };
            })
        ;

        $voter = new RestoreFilesVoter($decisionManager);
        $action = new CreateAction('tl_files', ['id' => 5, 'uuid' => random_bytes(16), 'path' => 'files/editor/foo.txt']);

        $this->assertSame($expected, $voter->vote($token, $action, ['contao_dc.tl_files']));
    }

    public static function permissionProvider(): iterable
    {
        yield 'allowed: abstain so the other voters decide' => [true, true, VoterInterface::ACCESS_ABSTAIN];
        yield 'no upload permission' => [false, true, VoterInterface::ACCESS_DENIED];
        yield 'outside of the file mounts' => [true, false, VoterInterface::ACCESS_DENIED];
    }
}
