<?php

/*
 * This file is part of CommSy.
 *
 * (c) Matthias Finck, Dirk Fust, Oliver Hankel, Iver Jackewitz, Michael Janneck,
 * Martti Jeenicke, Detlev Krause, Irina L. Marinescu, Timo Nolte, Bernd Pape,
 * Edouard Simon, Monique Strauss, Jose Mauel Gonzalez Vazquez, Johannes Schultze
 */

namespace App\Security\Authorization\Voter;

use App\Entity\Account;
use App\Entity\Files;
use App\Files\FilePermissionChecker;
use App\Security\Permission\Legacy\LegacyPermissionBridge;
use App\Services\LegacyEnvironment;
use cs_environment;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

class FileVoter extends Voter
{
    final public const DOWNLOAD = 'FILE_DOWNLOAD';

    private readonly cs_environment $legacyEnvironment;

    public function __construct(
        LegacyEnvironment $legacyEnvironment,
        private readonly FilePermissionChecker $filePermissionChecker,
        private readonly LegacyPermissionBridge $legacyBridge,
    ) {
        $this->legacyEnvironment = $legacyEnvironment->getEnvironment();
    }

    /**
     * The controller resolves the file first; an unknown file never gets here.
     */
    protected function supports($attribute, $subject): bool
    {
        return self::DOWNLOAD === $attribute && $subject instanceof Files;
    }

    protected function voteOnAttribute($attribute, $subject, TokenInterface $token): bool
    {
        assert($subject instanceof Files);
        /** @var ?Account $user */
        $user = $token->getUser();

        return $this->canDownload($subject, $user);
    }

    /**
     * SEE check goes through the Doctrine-side
     * {@see FilePermissionChecker::canSee()}; the external-viewer
     * fallback uses {@see FilePermissionChecker::canExternalViewerSee()}.
     * Mirrors the legacy two-branch logic in
     * `cs_file_item::maySee` + `mayExternalViewerSeeLinkedItem` 1:1.
     */
    private function canDownload(Files $file, ?Account $user): bool
    {
        $actor = $this->legacyBridge->userFromLegacy(
            $this->legacyEnvironment->getCurrentUserItem(),
        );

        if ($actor !== null && $this->filePermissionChecker->canSee($actor, $file, $this->legacyBridge->currentRoom())) {
            return true;
        }

        if ($user instanceof Account
            && $this->filePermissionChecker->canExternalViewerSee($file->getFilesId(), $user->getUsername())
        ) {
            return true;
        }

        return false;
    }
}
