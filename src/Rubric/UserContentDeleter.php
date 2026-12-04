<?php

namespace App\Rubric;

use App\Account\AccountSetting;
use App\Account\AccountSettingsManager;
use App\Assessment\AssessmentDeleter;
use App\Entity\Account;
use App\User\UserDeletionHelper;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

class UserContentDeleter
{
    /** @param iterable<RubricDeleter> $deleters */
    /** @param iterable<SubEntryRedactor> $subEntryRedactors */
    public function __construct(
        #[AutowireIterator('app.rubric.deleter')]
        private iterable $deleters,
        #[AutowireIterator('app.rubric.sub_entry_redactor')]
        private iterable $subEntryRedactors,
        private AccountSettingsManager $accountSettingsManager,
        private Connection $connection,
        private UserDeletionHelper $userDeletionHelper,
        private AssessmentDeleter $assessmentDeleter,
    ) {}

    /**
     * Erases the footprint of a user in a given context.
     *
     * - CASCADE_ITEMS: main entries deleted, sub-entries in surviving parent
     *   items redacted, references nullified.
     * - KEEP_ITEMS: nothing deleted, only references nullified.
     *
     * The strategy is handed in rather than derived here: a caller may have
     * a reason of its own to keep everything — a context whose entries are
     * not the person's to take, say — and that reads better as a value than
     * as an exception carved out further down.
     */
    public function eraseUserFootprint(int $userId, int $contextId, DeletionStrategy $strategy): void
    {
        // 1. Main entries via RubricDeleters.
        foreach ($this->deleters as $deleter) {
            if ($strategy === DeletionStrategy::CASCADE_ITEMS) {
                foreach ($deleter->findItemIdsCreatedBy($userId, $contextId) as $itemId) {
                    $deleter->softDeleteItem($itemId, $userId);
                }
            }

            $deleter->nullifyReferencesInContext($userId, $contextId);
        }

        // 1b. Tasks — auxiliary, not a rubric.
        if ($strategy === DeletionStrategy::CASCADE_ITEMS) {
            $this->userDeletionHelper->deleteUserTasks($userId, $contextId, $userId);
        }
        $this->userDeletionHelper->nullifyUserTaskReferences($userId, $contextId);

        // 1c. Assessments — auxiliary per-user ratings. KEEP preserves the
        //     numeric value in the rated item's average but erases authorship.
        if ($strategy === DeletionStrategy::CASCADE_ITEMS) {
            $this->assessmentDeleter->softDeleteAssessmentsByUser($userId, $contextId, $userId);
        }
        $this->assessmentDeleter->nullifyReferencesInContext($userId, $contextId);

        // 2. Sub-entries: never deleted, but redacted (CASCADE) and references nullified (always)
        foreach ($this->subEntryRedactors as $redactor) {
            if ($strategy === DeletionStrategy::CASCADE_ITEMS) {
                $redactor->redactContentOfUser($userId, $contextId);
            }

            $redactor->nullifyReferencesInContext($userId, $contextId);
        }

        // 3. Shared references (items table, files, links)
        $this->cleanupSharedReferences($userId, $contextId);
    }

    /**
     * Cleans up references in tables shared across all rubrics:
     * `files.creator_id` and `link_modifier_item`. The `items` table has no
     * `modifier_id` / `creator_id` — modifier history lives in
     * `link_modifier_item`.
     */
    private function cleanupSharedReferences(int $userId, int $contextId): void
    {
        $this->connection->executeStatement(
            'UPDATE files SET creator_id = NULL WHERE creator_id = :userId AND context_id = :contextId',
            ['userId' => $userId, 'contextId' => $contextId]
        );

        // Categories are the room's vocabulary: they stay, without the person.
        foreach (['creator_id', 'modifier_id'] as $column) {
            $this->connection->executeStatement(
                "UPDATE tag SET $column = NULL WHERE $column = :userId AND context_id = :contextId",
                ['userId' => $userId, 'contextId' => $contextId]
            );
        }

        $this->connection->executeStatement(
            'DELETE FROM link_modifier_item WHERE modifier_id = :userId AND item_id IN (SELECT item_id FROM items WHERE context_id = :contextId)',
            ['userId' => $userId, 'contextId' => $contextId]
        );
    }

    public function resolveStrategy(?Account $account): DeletionStrategy
    {
        if ($account === null) {
            return DeletionStrategy::KEEP_ITEMS;
        }

        $portal = $account->getPortal();
        if ($portal === null) {
            return DeletionStrategy::KEEP_ITEMS;
        }

        // A person who never made a choice follows the portal, not the
        // setting's built-in default.
        if ($portal->isAllowUserDefinedDeletionStrategy()) {
            $setting = $this->accountSettingsManager->findSetting(
                $account,
                AccountSetting::USER_DELETION_CASCADING_ITEMS
            );

            if (isset($setting['enabled'])) {
                return $setting['enabled']
                    ? DeletionStrategy::CASCADE_ITEMS
                    : DeletionStrategy::KEEP_ITEMS;
            }
        }

        return $portal->isCascadingUserDeletionStrategy()
            ? DeletionStrategy::CASCADE_ITEMS
            : DeletionStrategy::KEEP_ITEMS;
    }
}
