<?php

namespace Confur\Application;

use Confur\Config\Constants;
use Confur\Config\Settings;
use Confur\Domain\AnswerState;
use Confur\Logger\HasLogger;
use Confur\Services\Mailer;
use Confur\Storage\AnswerStore;

/**
 * Turns a registration form submission into a group's answer page.
 *
 * The form plugin has already created the `answer` post with the group(s)
 * and email filled in. From there, in order:
 * - a blocked address is told no, and its post deleted if the setting says so;
 * - a registration with no group is reported to the registrant;
 * - the post gets its title and an unguessable slug (the slug is the only
 *   thing protecting the answer page);
 * - with duplicate detection on, a repeat registration is trashed and the
 *   group is re-sent its existing link;
 * - otherwise the post gets the Not Started state, and the group is sent the
 *   link.
 */
class RegisterGroup
{
    use HasLogger;

    public function __construct(
        private readonly AnswerStore $store,
        private readonly DuplicateFinder $duplicates,
        private readonly Mailer $mailer,
        private readonly Settings $settings,
    ) {
    }

    public function register(int $postId): void
    {
        $registration = $this->store->load($postId);
        $email = (string) get_field(Constants::REGISTRATION_RECIPIENT_EMAIL, $postId);

        if ($this->settings->isBlocked($email)) {
            $this->reject($postId, $email);
            return;
        }

        if ($registration->groupId === null) {
            self::logWarning('Registration has no group', ['post_id' => $postId]);
            $this->mailer->sendRegistrationError(
                $email,
                'Error: Missing Group',
                'There was an issue with your registration: no group was given.'
            );
            return;
        }

        $groupName = self::groupName($registration->groupId, $registration->fellowGroupId);

        // Before the duplicate check, so that a repeat is in the bin under its
        // group's name, and is as private as any other if it is restored.
        self::nameAfterGroup($postId, $groupName);

        if ($this->settings->duplicateDetection) {
            $existing = $this->duplicates->find($registration->groupId, $registration->fellowGroupId, $email, $postId);

            if ($existing !== null) {
                $this->resendExisting($postId, $existing->postId, $registration->groupId, $groupName, $email);
                return;
            }
        }

        // Not Started until the group presses Start on its answer page, or
        // saves from a page without the button (see SaveAnswers).
        update_field(Constants::STATUS_FIELD, AnswerState::NotStarted->value, $postId);

        $this->mailer->sendConfirmation(
            $email,
            $groupName,
            get_permalink($postId) ?: '',
            self::allocatedCommittee($registration->groupId)
        );
    }

    /**
     * The name a registration goes by: its group, or both groups for a
     * pair, each cut to 85 characters so the title stays a sensible length.
     */
    public static function groupName(int $groupId, ?int $fellowGroupId): string
    {
        $name = get_the_title($groupId);

        if ($fellowGroupId !== null) {
            $name = substr($name, 0, 85) . ' and ' . substr(get_the_title($fellowGroupId), 0, 85);
        }

        return $name;
    }

    /** Replace the form plugin's placeholder title and slug with the group's own. */
    private static function nameAfterGroup(int $postId, string $groupName): void
    {
        // The group's name alone: the answer page's [header] says "Answers
        // from", and the admin lists read better without it on every row.
        $postData = ['ID' => $postId, 'post_title' => $groupName];
        $slug = self::unguessableSlug($groupName);

        // Without a slug, leave post_name out and let WordPress derive one,
        // rather than blanking it.
        if ($slug !== null) {
            $postData['post_name'] = $slug;
        }

        wp_update_post($postData);
    }

    private function reject(int $postId, string $email): void
    {
        self::logNotice('Registration from a blocked address rejected', ['post_id' => $postId]);

        if ($this->settings->deleteBlockedPosts) {
            wp_delete_post($postId, true);
        }

        $this->mailer->sendRegistrationBlocked($email);
    }

    private function resendExisting(int $postId, int $existingId, int $groupId, string $groupName, string $email): void
    {
        self::logInfo('Duplicate registration trashed; existing link resent', ['post_id' => $postId, 'existing_post_id' => $existingId]);

        wp_trash_post($postId);

        $this->mailer->sendConfirmation(
            $email,
            $groupName,
            get_permalink($existingId) ?: '',
            self::allocatedCommittee($groupId),
            true
        );
    }

    private static function allocatedCommittee(int $groupId): string
    {
        $allocation = get_field(Constants::ALLOCATION_FIELD, $groupId);

        return is_scalar($allocation) ? (string) $allocation : '';
    }

    /**
     * A random prefix plus the group name. The answer page is reachable by
     * anyone with the link, so the prefix is what keeps it private.
     */
    private static function unguessableSlug(string $groupName): ?string
    {
        if ($groupName === '') {
            return null;
        }

        try {
            $prefix = substr(hash('sha256', random_bytes(16)), 0, 16);
        } catch (\Exception $e) {
            self::logError('Could not generate an answer page slug prefix', self::exceptionContext($e));
            return null;
        }

        return $prefix . '_' . str_replace('-', '_', sanitize_title($groupName));
    }
}
