<?php

/*
 * This file is part of CommSy.
 *
 * (c) Matthias Finck, Dirk Fust, Oliver Hankel, Iver Jackewitz, Michael Janneck,
 * Martti Jeenicke, Detlev Krause, Irina L. Marinescu, Timo Nolte, Bernd Pape,
 * Edouard Simon, Monique Strauss, Jose Mauel Gonzalez Vazquez, Johannes Schultze
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

namespace App\Security\Authorization\Voter;

use App\Entity\Account;
use App\Entity\User;
use App\Repository\UserRepository;
use App\Services\CurrentUserResolver;
use App\Utils\RequestContext;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Doctrine-native replacement for cs_user_item::isAllowedToCreateContext().
 *
 * Reproduces the legacy 4-branch decision table 1:1 (pinned by
 * {@see \Tests\Integration\Security\ContextCreateCharacterizationTest}):
 *
 *   1. guest / no membership                -> false
 *   2. root                                 -> true
 *   3. context is portal AND moderator      -> true
 *   4. per-user extra IS_ALLOWED_TO_CREATE_CONTEXT:
 *        '-1' (loose)                        -> false
 *        any other value != 'standard'        -> true
 *        'standard' (default / unset)         -> Account->AuthSource->getCreateRoom()
 *
 * The per-user setting is persisted in user.extras. PortalSettings
 * Controller writes 'standard', '1' or '-1'; up to 10.6 it wrote a PHP bool,
 * which legacy cs_user_item (no declare(strict_types)) coerces through a
 * ": string" return: true -> "1", false -> "". Doctrine maps `extras` as
 * Types::ARRAY and preserves the RAW bool, so we replicate that coercion
 * here before the loose comparisons — stored false allows, as in legacy.
 */
class ContextCreateVoter extends Voter
{
    final public const CONTEXT_CREATE = 'CONTEXT_CREATE';

    public function __construct(
        private readonly CurrentUserResolver $currentUserResolver,
        private readonly RequestContext $requestContext,
        private readonly RequestStack $requestStack,
        private readonly UserRepository $userRepository,
    ) {
    }

    protected function supports($attribute, $subject): bool
    {
        return self::CONTEXT_CREATE === $attribute;
    }

    protected function voteOnAttribute($attribute, $subject, TokenInterface $token): bool
    {
        // The Voter stays subject-less (every caller asks about the current
        // actor in the current context — the legacy method had no param).
        // It only gathers the ambient inputs and delegates the decision to
        // the pure, directly testable/reusable decide().
        $account = $this->currentUserResolver->getAccount();

        return $this->decide(
            $this->currentUserResolver->getUser(),
            $account,
            $this->currentContextIsPortal(),
            $this->portalProfile($account),
        );
    }

    /**
     * Pure 1:1 port of the legacy decision table — no ambient state, so
     * it is unit-testable and reusable for "could THIS user/account
     * create a context" questions without a request/token.
     */
    public function decide(?User $user, ?Account $account, bool $contextIsPortal, ?User $portalProfile = null): bool
    {
        // 1. guest: no account, or an account with no (non-deleted)
        //    membership in the current context — legacy leaves the empty
        //    status-0 user item, whose isGuest() short-circuits to false.
        if (null === $account || null === $user || $user->isGuest()) {
            return false;
        }

        // 2. root
        if ($user->isRoot()) {
            return true;
        }

        // 3. portal context + moderator
        if ($contextIsPortal && $user->isModerator()) {
            return true;
        }

        // 4. per-user extra: the account administration sets it on the portal
        //    profile, older versions also left it on single room profiles
        $value = $this->choiceOf($portalProfile);
        if ('standard' === $value) {
            $value = $this->choiceOf($user);
        }

        if ('standard' !== $value) {
            // legacy: `-1 == $value` (loose) — "-1" denies, "1"/"" allow
            return -1 != $value;
        }

        return (bool) $account->getAuthSource()?->getCreateRoom();
    }

    /**
     * The stored choice, replicating the legacy ": string" coercion.
     */
    private function choiceOf(?User $profile): string
    {
        return (string) (($profile?->getExtras() ?? [])['IS_ALLOWED_TO_CREATE_CONTEXT'] ?? 'standard');
    }

    private function portalProfile(?Account $account): ?User
    {
        $portalId = $account?->getPortal()?->getId();

        return null === $portalId
            ? null
            : $this->userRepository->findByAccountIdAndContext($account->getId(), $portalId);
    }

    private function currentContextIsPortal(): bool
    {
        $request = $this->requestStack->getCurrentRequest();
        if (null === $request) {
            return false;
        }

        return null === $this->requestContext->fetchRoom($request)
            && null !== $this->requestContext->fetchPortal($request);
    }
}
