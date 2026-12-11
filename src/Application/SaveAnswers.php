<?php

namespace Confur\Application;

use Confur\Config\Constants;
use Confur\Domain\AnswerKey;
use Confur\Domain\AnswerState;
use Confur\Domain\QuestionSet;
use Confur\Domain\SaveTime;
use Confur\Journal\HasJournal;
use Confur\Logger\HasLogger;
use Confur\Services\Mailer;
use Confur\Storage\AnswerStore;

/**
 * Saves a group's answers from its answer page.
 *
 * The rules, in order:
 * - the target must be an existing `answer` post that is not cancelled;
 * - the submission is recorded in Sentinel's journal before anything is written;
 * - each changed answer is written;
 * - the group may ask for Draft or Complete, but Complete needs an answer to
 *   every question in the set — otherwise it is saved as a Draft and the
 *   group is told how many remain;
 * - Complete records the completion time and thanks the group by email.
 *
 * start() is the Start button on an answer page: it moves a Not Started
 * registration to Draft and writes nothing else. A save does the same as a
 * side effect, since it always lands on Draft or Complete.
 */
class SaveAnswers
{
    use HasJournal;
    use HasLogger;

    public function __construct(
        private readonly AnswerStore $store,
        private readonly Mailer $mailer,
    ) {
    }

    /**
     * @param array<mixed> $submitted The submitted form: answer fields plus anything else.
     * @param mixed $requestedState What the group asked for (the button it pressed).
     * @throws SubmissionRejected When the post cannot take answers.
     */
    public function save(int $postId, array $submitted, mixed $requestedState): SaveResult
    {
        $this->assertWritable($postId);

        $this->journalSubmission($postId, $submitted);

        $this->writeAnswers($postId, $submitted);

        [$state, $message] = $this->decideState($postId, $requestedState);

        // In the date-time picker's own format (see SaveTime), so it sorts
        // and the edit screen can read it.
        $updated = current_time('mysql');

        update_field(Constants::UPDATED_FIELD, $updated, $postId);
        update_field(Constants::STATUS_FIELD, $state->value, $postId);
        update_field(Constants::COMPLETION_FIELD, $state === AnswerState::Complete ? $updated : '', $postId);

        wp_publish_post($postId);

        if ($state === AnswerState::Complete) {
            try {
                $this->mailer->sendCompletion((string) get_field(Constants::EMAIL_FIELD, $postId), get_the_title($postId));
            } catch (\Throwable $e) {
                self::logError('Completion email failed', ['post_id' => $postId] + self::exceptionContext($e));
            }
        }

        // Shown to the group as the status endpoint shows it (the field's
        // return format), so the page reads the same before and after a save.
        return new SaveResult($state, SaveTime::display($updated), $message ?? 'Answers Saved as ' . $state->value);
    }

    /**
     * The group pressed Start: a Not Started registration becomes a Draft.
     *
     * Only the state changes. The last-saved time is left alone, because no
     * answers were saved. Starting one that has already started changes
     * nothing, so a second device pressing Start is harmless.
     *
     * @throws SubmissionRejected When the post cannot take answers.
     */
    public function start(int $postId): SaveResult
    {
        $this->assertWritable($postId);

        $stored = get_field(Constants::STATUS_FIELD, $postId);
        $state = AnswerState::orDraft($stored);

        if ($state === AnswerState::NotStarted) {
            $state = AnswerState::Draft;
            update_field(Constants::STATUS_FIELD, $state->value, $postId);
            self::logInfo('Answers started', ['post_id' => $postId]);
        }

        $updated = (string) get_field(Constants::UPDATED_FIELD, $postId);

        return new SaveResult(
            $state,
            $updated !== '' ? SaveTime::display($updated) : 'N/A',
            'Answers Started'
        );
    }

    /**
     * A safety net: the submission, as received, is recorded in Sentinel's
     * journal before anything is written, so the answers survive anything
     * that goes wrong in the save. Failing to record it never stops the save.
     *
     * @param array<mixed> $submitted
     */
    private function journalSubmission(int $postId, array $submitted): void
    {
        try {
            $id = self::journal([
                'event' => 'answers_submitted',
                'post_id' => $postId,
                'page' => get_permalink($postId) ?: '',
                'submitted' => $submitted,
            ]);
        } catch (\Throwable $e) {
            self::logError('Submission could not be journalled', ['post_id' => $postId] + self::exceptionContext($e));
            return;
        }

        // Null without Sentinel, or when Sentinel refused the entry (it logs
        // why on the same channel).
        if ($id === null) {
            self::logWarning('Submission was not journalled', ['post_id' => $postId]);
        }
    }

    /** @throws SubmissionRejected */
    private function assertWritable(int $postId): void
    {
        // An id can name any post on the site, so the type has to be checked:
        // without it a submission could write answer fields onto, and
        // publish, an unrelated post.
        if (get_post_status($postId) === false || get_post_type($postId) !== Constants::ANSWER_CUSTOM_TYPE) {
            throw SubmissionRejected::notFound();
        }

        // A cancelled registration is read-only. The client disables its
        // buttons, but that is a convenience, not the enforcement.
        if (AnswerState::fromStored(get_field(Constants::STATUS_FIELD, $postId)) === AnswerState::Cancelled) {
            throw SubmissionRejected::cancelled();
        }
    }

    /** @param array<mixed> $submitted */
    private function writeAnswers(int $postId, array $submitted): void
    {
        foreach ($submitted as $fieldName => $value) {
            $key = AnswerKey::parse((string) $fieldName);

            if ($key === null || !is_scalar($value)) {
                continue;
            }

            $text = sanitize_textarea_field((string) $value);

            if ($this->store->value($key->fieldName(), $postId) === $text) {
                continue;
            }

            // Field keys and post IDs only: the answers are members' words
            // and do not belong in the log.
            if (!$this->store->saveAnswer($postId, $key, $text)) {
                self::logError('Answer could not be saved', ['post_id' => $postId, 'field' => $key->fieldName()]);
            }
        }
    }

    /**
     * Draft or Complete, and a message if Complete was refused.
     *
     * @return array{0: AnswerState, 1: string|null}
     */
    private function decideState(int $postId, mixed $requestedState): array
    {
        $requested = AnswerState::fromStored($requestedState);

        // Anything else, including Cancelled, is saved as a draft.
        if ($requested !== AnswerState::Complete) {
            return [AnswerState::Draft, null];
        }

        $unanswered = count(QuestionSet::current()->unanswered($this->store->load($postId, true)->answers));

        if ($unanswered === 0) {
            return [AnswerState::Complete, null];
        }

        self::logInfo('Complete requested with questions unanswered; saved as Draft', ['post_id' => $postId, 'unanswered' => $unanswered]);

        return [
            AnswerState::Draft,
            sprintf(
                'Answers Saved as Draft: %d %s still %s an answer.',
                $unanswered,
                $unanswered === 1 ? 'question' : 'questions',
                $unanswered === 1 ? 'needs' : 'need'
            ),
        ];
    }
}
