<?php

namespace Confur\Shortcodes;

use Confur\Application\RegisterGroup;
use Confur\Config\Constants;
use Confur\Domain\QuestionSet;
use Confur\Repositories\AnswerRepository;
use Confur\Storage\AnswerStore;

/**
 * Answer-related shortcodes
 */
class AnswerShortcode
{
    public const COLUMNS_STYLE_HANDLE = 'confur-columns';

    /**
     * The layout of the progress table and of the control's buttons: six equal
     * columns, or fewer when a sixth of the width is too narrow for a column's
     * text (8em holds "All Committees"); the rest flow onto the next row. In
     * :where(), so any theme or Divi rule overrides it.
     */
    public const COLUMNS_CSS = ':where(.confur-progress,.confur-buttons){display:grid;'
        . 'grid-template-columns:repeat(auto-fill,minmax(max(8em,(100% - 5em)/6),1fr));gap:.75em 1em}';

    private AnswerRepository $answerRepository;

    public function __construct()
    {
        $this->answerRepository = new AnswerRepository();
    }

    /**
     * @param string $selector
     * @param int|string|false $post_id
     * @param bool $format_value
     * @return mixed ACF returns whatever the field holds.
     */
    public function getField($selector, $post_id = false, $format_value = true)
    {
        return \get_field($selector, $post_id, $format_value);  // Calls global
    }

    /**
     * @return int|false Post ID, or false outside the loop.
     */
    public function getTheId()
    {
        return \get_the_ID();  // Calls global
    }

    /**
     * Generate answer field
     *
     * @param array<string, mixed> $atts Shortcode attributes
     * @return string Rendered HTML
     */
    public function generateAnswerField(array $atts = []): string
    {
        $committee = isset($atts['committee']) ? sanitize_text_field($atts['committee']) : '';
        $question = isset($atts['question']) ? sanitize_text_field($atts['question']) : '';
        $hidden = isset($atts['hidden']) && filter_var($atts['hidden'], FILTER_VALIDATE_BOOLEAN);

        $name = 'c' . esc_attr($committee) . '_a' . esc_attr($question);

        $existingValue = $this->answerRepository->getValue($name);
        $safeValue = !empty($existingValue) ? esc_textarea($existingValue) : '';

        $labelText = $hidden
            ? sprintf('Answer %s', esc_html($question))
            : sprintf('Answer %s.%s', esc_html($committee), esc_html($question));

        $label = sprintf(
            '<label class="answer" for="%s">%s</label>',
            esc_attr($name),
            $labelText
        );

        $textarea = sprintf(
            '<textarea class="answer" name="%s" id="%s" placeholder="">%s</textarea>',
            esc_attr($name),
            esc_attr($name),
            $safeValue
        );

        $textareaExisting = sprintf(
            '<textarea class="existing-answer" id="e_%s" readonly>%s</textarea>',
            esc_attr($name),
            $safeValue
        );

        // A note on the question, for whoever is at this browser. It has no
        // name, so it is never part of a save: the answer script keeps it in
        // this browser's localStorage and nowhere else.
        // Styled inline: themes and Divi layouts style label.answer and
        // textarea.answer, but know nothing of this box.
        $notes = sprintf(
            '<label class="answer-note" for="n_%1$s" style="display: block; margin: 12px 0 4px; font-size: 16px;">Notes</label>'
            . '<textarea class="answer-note" id="n_%1$s" data-confur-note="%1$s" '
            . 'style="display: block; width: 100%%; height: 12em; box-sizing: border-box; padding: 4px;" '
            . 'placeholder="Your notes on this question. Kept on this device only, never sent or shared."></textarea>',
            esc_attr($name)
        );

        return $label . $textarea . $textareaExisting . $notes;
    }

    /**
     * Generate question
     *
     * @param array<string, mixed> $atts Shortcode attributes
     * @param string|null $content Shortcode content
     * @return string Rendered HTML
     */
    public function generateQuestion(array $atts = [], ?string $content = null): string
    {
        $question = trim((string) ($atts['number'] ?? ''));
        $committee = trim((string) ($atts['committee'] ?? ''));
        $hidden = isset($atts['hidden']) && filter_var($atts['hidden'], FILTER_VALIDATE_BOOLEAN);

        $name = 'c' . $committee . '_q' . $question;
        // WordPress passes null for a self-closing shortcode, which is how
        // this one is often written.
        $content = do_shortcode($content ?? '');

        $headerText = $hidden
            ? sprintf('Question %s', $question)
            : sprintf('Question %s.%s', $committee, $question);

        return sprintf(
            '<h3 id="%s">%s</h3>%s',
            esc_attr($name),
            esc_html($headerText),
            $content
        );
    }

    /**
     * Generate committee
     *
     * @param array<string, mixed> $atts Shortcode attributes
     * @param string|null $content Shortcode content
     * @return string Rendered HTML
     */
    public function generateCommittee(array $atts = [], ?string $content = null): string
    {
        $number = sanitize_text_field(trim((string) ($atts['number'] ?? '')));
        $id = 'c' . $number;

        // Check if name attribute exists, otherwise use default "Committee {number}"
        $title = isset($atts['name']) ? sanitize_text_field(trim($atts['name'])) : 'Committee ' . $number;

        // WordPress passes null for a self-closing shortcode, which is how
        // this one is often written.
        $content = do_shortcode($content ?? '');

        return sprintf(
            '<div id="g_%s"><h2>%s</h2>%s</div>',
            esc_attr($id),
            esc_html($title),
            $content
        );
    }

    /**
     * Generate start committee
     *
     * @param array<string, mixed> $atts Shortcode attributes
     * @return string Rendered HTML
     */
    public function generateStartCommittee(array $atts = []): string
    {
        $number = trim((string) ($atts['number'] ?? ''));
        $id = 'c' . $number;

        return sprintf(
            '<div id="%s"><h2>Committee %s</h2>',
            esc_attr($id),
            esc_html($number)
        );
    }

    /**
     * Generate end committee
     *
     * @return string Rendered HTML
     */
    public function generateEndCommittee(): string
    {
        return '</div>';
    }

    /**
     * Generate header: the registered group's name, or both names for a pair.
     * Renders nothing without a group, rather than an empty heading.
     *
     * @return string Rendered HTML
     */
    public function generateHeader(): string
    {
        $groupId = AnswerStore::normalizePostId(get_field(Constants::GROUP_FIELD));
        $fellowGroupId = AnswerStore::normalizePostId(get_field(Constants::FELLOW_GROUP_FIELD));

        if ($groupId === null) {
            return '';
        }

        return sprintf('<h2>%s</h2>', esc_html(RegisterGroup::groupName($groupId, $fellowGroupId)));
    }

    /**
     * [configure_form] — retired; renders nothing.
     *
     * It added the hidden "action" field the old admin-post.php submission
     * needed. Answers now save through the REST API, so the field has no
     * use, but existing answer pages still contain the shortcode: it stays
     * registered so they do not show the raw "[configure_form …]" text.
     *
     * @param array<string, mixed>|string $atts Shortcode attributes (unused)
     */
    public function configureCustomForm(array|string $atts = []): string
    {
        return '';
    }

    /**
     * Generate status
     *
     * @param array<string, mixed> $atts Shortcode attributes
     * @return string Rendered HTML
     */
    public function generateStatus(array $atts): string
    {
        return sprintf(
            '<p class="middle important" id="%sDirty">You have made unsaved changes!</p>',
            esc_attr($atts['position'])
        );
    }

    /**
     * Register the built-in column layout. It is only printed on a page that
     * renders [progress_table] or [control], which enqueue it.
     */
    public static function registerStyle(): void
    {
        wp_register_style(self::COLUMNS_STYLE_HANDLE, false, [], CONFUR_VERSION);
        wp_add_inline_style(self::COLUMNS_STYLE_HANDLE, self::COLUMNS_CSS);
    }

    /**
     * Generate progress table: one column per committee, six to a row, and
     * fewer where the page is too narrow for six (see COLUMNS_CSS).
     *
     * @return string Rendered HTML
     */
    public function generateProgressTable(): string
    {
        $questions = QuestionSet::current();

        wp_enqueue_style(self::COLUMNS_STYLE_HANDLE);

        $html = '<div id="progress" class="confur-progress">';

        // One column per committee; the client fills in each s_cN value.
        foreach ($questions->committees() as $committee) {
            $html .= sprintf(
                '<div class="confur-progress-item"><a href="#g_c%1$d" class="status-link"><strong>%2$s</strong></a><div class="value" id="s_c%1$d">Not Started</div></div>',
                $committee,
                esc_html($questions->committeeLabel($committee))
            );
        }

        $html .= '</div>';

        return $html;
    }

    /**
     * Generate control
     *
     * The Save Draft / Save Complete buttons, side by side in the progress
     * table's columns, with status and last saved under them. It carries a
     * Start button too, hidden: the answer script shows it only while the
     * registration is Not Started, and the answer boxes stay hidden until it is
     * pressed. So every answer page can be started, whether or not its layout
     * has a [start_answers] button.
     *
     * The wrapper is what the answer script hides on a cancelled registration.
     *
     * @param array<string, mixed> $atts Shortcode attributes
     * @return string Rendered HTML
     */
    public function generateControl(array $atts): string
    {
        $position = esc_attr($atts['position']);

        wp_enqueue_style(self::COLUMNS_STYLE_HANDLE);

        // A class, not the id "buttons" it had: a page can have two controls,
        // and the answer layout's own CSS stacked the buttons by that id.
        $html = '<div class="confur-control"><div class="confur-buttons">';
        $html .= sprintf(
            '<button type="button" class="submit start-answers" id="%sStart" data-confur-start="control" style="display: none;">Start</button>',
            $position
        );
        $html .= sprintf(
            '<button type="button" class="submit" id="%sSubmit" name="submit_answers" value="Draft" disabled>Save Draft</button>',
            $position
        );
        $html .= sprintf(
            '<button type="button" class="submit" id="%sFinish" name="submit_answers" value="Complete" disabled>Save Complete</button>',
            $position
        );
        $html .= '</div>';
        $html .= sprintf('<div><strong>Status: </strong><span id="%sSaveState"></span></div>', $position);
        $html .= sprintf('<div><strong>Last Saved: </strong><span id="%sSaveTime"></span></div>', $position);
        $html .= '</div>';

        return $html;
    }

    /**
     * [start_answers] — the button that opens the answer sheet for typing.
     *
     * While the registration is Not Started the answer script hides every
     * answer box and disables the save buttons until Start is pressed, so the
     * sheet can be shared with a group before anyone writes on it. [control]
     * has a Start button of its own; this one puts another wherever the
     * layout wants it, and stays (disabled) once the sheet is started.
     *
     * @param array<string, mixed>|string $atts Shortcode attributes: label (default "Start")
     * @return string Rendered HTML
     */
    public function generateStartButton(array|string $atts = []): string
    {
        // WordPress passes an empty string, not an array, when the
        // shortcode has no attributes.
        $atts = is_array($atts) ? $atts : [];
        $label = trim(sanitize_text_field((string) ($atts['label'] ?? '')));

        return sprintf(
            '<div id="start"><button type="button" class="submit start-answers" id="startAnswers">%s</button></div>',
            esc_html($label !== '' ? $label : 'Start')
        );
    }

    /**
     * Generate allocated committee display
     *
     * Displays "Allocated Committee (Number)" if the registration's group
     * has a populated allocation field. The All Committees committee displays
     * as "Last Question".
     *
     * @param array<string, mixed> $atts Shortcode attributes
     * @return string Rendered HTML or empty string if no allocation
     */
    public function generateAllocatedCommittee(array $atts = []): string
    {
        $groupId = AnswerStore::normalizePostId($this->getField(Constants::GROUP_FIELD));

        if ($groupId === null) {
            return '';
        }

        // The Allocation field group sits on the tsml_group post.
        $allocation = $this->getField(Constants::ALLOCATION_FIELD, $groupId);

        if (empty($allocation)) {
            return '';
        }

        // Sanitize the allocation value
        $committeeNumber = is_numeric($allocation) ? intval($allocation) : sanitize_text_field($allocation);

        // The All Committees committee holds a single closing question, so
        // it is described as "Last Question" rather than by number.
        if (is_int($committeeNumber) && QuestionSet::current()->isAllCommittees($committeeNumber)) {
            return sprintf(
                '<p class="allocated-committee">To start, your group has been allocated: <a href="#g_c%1$d" class="status-link">Last Question</a> (Under All Committee\'s)</p>',
                $committeeNumber
            );
        }

        return sprintf(
            '<p class="allocated-committee">To start, your group has been allocated: <a href="#g_c%1$d" class="status-link">Committee %1$d</a></p>',
            $committeeNumber
        );
    }
}
