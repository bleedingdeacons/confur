<?php

namespace Tests\Unit\Shortcodes;

use BleedingDeacons\WpMocks\WpState;
use Brain\Monkey\Functions;
use Confur\Repositories\AnswerRepository;
use Confur\Services\ShortcodeService;
use Confur\Shortcodes\AnswerShortcode;
use Mockery;

/*
 * Test class for AnswerShortcode
 *
 * This test works in both environments:
 * - Inside WordPress (Local by Flywheel) - uses WordPress functions
 * - Outside WordPress (standalone) - uses mocked functions from bootstrap
 */

// Track if we're in WordPress environment
function answerShortcodeInWordPress(): bool
{
    return defined('ABSPATH') && function_exists('get_post_meta');
}

beforeAll(function () {
    // Detect WordPress environment
    if (answerShortcodeInWordPress()) {
        echo "Running tests inside WordPress environment\n";
    } else {
        echo "Running tests in standalone mode (mocked WordPress functions)\n";
    }
});

beforeEach(function () {
    // Mock the AnswerRepository
    $this->answerRepositoryMock = Mockery::mock(AnswerRepository::class);

    // Create instance with mocked repository
    $this->shortcode = new AnswerShortcode();

    // Use reflection to inject the mock
    $reflection = new \ReflectionClass($this->shortcode);
    $property = $reflection->getProperty('answerRepository');
    $property->setValue($this->shortcode, $this->answerRepositoryMock);
});

afterEach(function () {
    // Clean up WordPress globals if we modified them
    if (answerShortcodeInWordPress()) {
        global $post;
        $post = null;
    }
});

it('generates an answer field with no existing value', function () {
    $this->answerRepositoryMock
        ->shouldReceive('getValue')
        ->with('c1_a5')
        ->once()
        ->andReturn('');

    $result = $this->shortcode->generateAnswerField([
        'committee' => '1',
        'question' => '5'
    ]);

    expect($result)->toContain(
        '<label class="answer" for="c1_a5">Answer 1.5</label>',
        '<textarea class="answer" name="c1_a5" id="c1_a5"',
        '<textarea class="existing-answer" id="e_c1_a5"',
    );
});

it('puts a Notes box under the answer that is never saved to the server', function () {
    $this->answerRepositoryMock
        ->shouldReceive('getValue')
        ->with('c1_a5')
        ->once()
        ->andReturn('');

    $result = $this->shortcode->generateAnswerField([
        'committee' => '1',
        'question' => '5'
    ]);

    // After the answer, and with no name: a save sends only named cN_aM
    // fields, so the note cannot reach the server. Its id does not start
    // with "c", so the answer script does not take it for an answer box.
    expect($result)->toContain(
        '<label class="answer-note" for="n_c1_a5" style="display: block;',
        '>Notes</label>',
        'style="display: block; width: 100%; height: 12em;',
        '<textarea class="answer-note" id="n_c1_a5" data-confur-note="c1_a5"',
    )
        ->and(strpos($result, 'id="n_c1_a5"'))->toBeGreaterThan(strpos($result, 'id="c1_a5"'))
        ->and($result)->toMatch('/<textarea class="answer-note"(?![^>]*\bname=)[^>]*>/');
});

it('generates an answer field with an existing value', function () {
    $existingAnswer = 'This is my existing answer';

    $this->answerRepositoryMock
        ->shouldReceive('getValue')
        ->with('c2_a3')
        ->once()
        ->andReturn($existingAnswer);

    $result = $this->shortcode->generateAnswerField([
        'committee' => '2',
        'question' => '3'
    ]);

    expect($result)->toContain($existingAnswer, 'name="c2_a3"');
});

it('generates a hidden answer field', function () {
    $this->answerRepositoryMock
        ->shouldReceive('getValue')
        ->with('c1_a1')
        ->once()
        ->andReturn('');

    $result = $this->shortcode->generateAnswerField([
        'committee' => '1',
        'question' => '1',
        'hidden' => 'true'
    ]);

    expect($result)->toContain('Answer 1</label>')
        ->not->toContain('Answer 1.1</label>');
});

it('escapes html in answer values', function () {
    // wp-mocks' escaping stubs pass their input through by design, so a
    // test that is genuinely about escaping has to supply the real thing.
    // The answer value lands in a <textarea>, hence esc_textarea.
    $escape = static fn (mixed $text): string => htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
    Functions\when('esc_html')->alias($escape);
    Functions\when('esc_textarea')->alias($escape);

    $maliciousContent = '<script>alert("xss")</script>';

    $this->answerRepositoryMock
        ->shouldReceive('getValue')
        ->with('c1_a1')
        ->once()
        ->andReturn($maliciousContent);

    $result = $this->shortcode->generateAnswerField([
        'committee' => '1',
        'question' => '1'
    ]);

    expect($result)->not->toContain('<script>')
        ->toContain('&lt;script&gt;');
});

it('generates a question with committee and number', function () {
    $result = $this->shortcode->generateQuestion(
        ['number' => '3', 'committee' => '2'],
        'What is your question?'
    );

    expect($result)->toContain('<h3 id="c2_q3">Question 2.3</h3>', 'What is your question?');
});

it('generates a hidden question', function () {
    $result = $this->shortcode->generateQuestion(
        ['number' => '5', 'committee' => '1', 'hidden' => 'true'],
        'Hidden question content'
    );

    expect($result)->toContain('Question 5</h3>')
        ->not->toContain('Question 1.5');
});

it('generates a committee with the default name', function () {
    $result = $this->shortcode->generateCommittee(
        ['number' => '3'],
        '<p>Committee content</p>'
    );

    expect($result)->toContain('<div id="g_c3">', '<h2>Committee 3</h2>', '<p>Committee content</p>');
});

it('generates a committee with a custom name', function () {
    $result = $this->shortcode->generateCommittee(
        ['number' => '1', 'name' => 'Finance Committee'],
        '<p>Finance content</p>'
    );

    expect($result)->toContain('<h2>Finance Committee</h2>')
        ->not->toContain('Committee 1');
});

it('generates the start of a committee', function () {
    $result = $this->shortcode->generateStartCommittee(['number' => '4']);

    expect($result)->toEqual('<div id="c4"><h2>Committee 4</h2>');
});

it('escapes attributes in question and committee headings', function () {
    $evil = '"><script>x</script>';

    $question = $this->shortcode->generateQuestion(['number' => $evil, 'committee' => '1']);
    $start = $this->shortcode->generateStartCommittee(['number' => $evil]);

    expect($question)->not->toContain('<script>')
        ->and($start)->not->toContain('<script>')
        // The quote can't close the id attribute early.
        ->and($start)->toStartWith('<div id="c&quot;&gt;&lt;script&gt;');
});

it('tolerates missing attributes', function () {
    expect($this->shortcode->generateQuestion([]))->toContain('<h3 id="c_q">')
        ->and($this->shortcode->generateStartCommittee([]))->toBe('<div id="c"><h2>Committee </h2>');
});

it('generates the end of a committee', function () {
    $result = $this->shortcode->generateEndCommittee();

    expect($result)->toEqual('</div>');
});

it('generates a header of just the group name', function () {
    Functions\when('get_field')->alias(fn (string $name) => $name === 'group' ? 500 : null);
    Functions\when('get_the_title')->justReturn('Monday Group');

    expect($this->shortcode->generateHeader())->toBe('<h2>Monday Group</h2>');
});

it('generates no header without a group', function () {
    Functions\when('get_field')->justReturn(null);

    expect($this->shortcode->generateHeader())->toBe('');
});

it('renders nothing for the retired configure_form shortcode', function () {
    // Existing pages still contain [configure_form action="…"]; it must
    // disappear quietly rather than add a field nothing reads — including
    // when WordPress passes '' for a shortcode with no attributes.
    expect($this->shortcode->configureCustomForm(['action' => 'answer_submission']))->toBe('')
        ->and($this->shortcode->configureCustomForm(''))->toBe('');
});

it('generates the status', function () {
    $result = $this->shortcode->generateStatus(['position' => 'top']);

    expect($result)->toContain('<p class="middle important" id="topDirty">', 'You have made unsaved changes!');
});

it('generates the progress table', function () {
    $result = $this->shortcode->generateProgressTable();

    expect($result)->toContain('<div id="progress" class="confur-progress">')
        ->not->toContain('<table')
        ->and(substr_count($result, 'class="confur-progress-item"'))->toBe(7);

    // Check for all 6 committees
    for ($i = 1; $i <= 6; $i++) {
        expect($result)->toContain("href=\"#g_c{$i}\"", "Committee {$i}", "id=\"s_c{$i}\"");
    }

    // Check for "All Committees" row
    expect($result)->toContain('All Committees', 'id="s_c7"')
        ->toContain('Not Started');
});

it('enqueues the column style only when the table or a control renders', function (callable $render) {
    expect(WpState::$enqueued)->toBe([]);

    $render($this->shortcode);

    expect(WpState::$enqueued)->toBe([['fn' => 'wp_enqueue_style', 'handle' => AnswerShortcode::COLUMNS_STYLE_HANDLE]]);
})->with([
    'the progress table' => [fn (AnswerShortcode $s) => $s->generateProgressTable()],
    'a control' => [fn (AnswerShortcode $s) => $s->generateControl(['position' => 'top'])],
]);

it('registers the column style with the shortcodes', function () {
    (new ShortcodeService())->registerShortcodes();

    expect(WpState::$enqueued)->toContain(
        ['fn' => 'wp_register_style', 'handle' => AnswerShortcode::COLUMNS_STYLE_HANDLE],
        ['fn' => 'wp_add_inline_style', 'handle' => AnswerShortcode::COLUMNS_STYLE_HANDLE]
    );
});

it('builds the progress table from the question set', function () {
    \Brain\Monkey\Filters\expectApplied('confur_question_set')->andReturn([1 => 2, 2 => 1, 3 => 1]);

    $result = $this->shortcode->generateProgressTable();

    // The filter dropped committee 7, which held the All Committees question,
    // so this set has none: committee 3 is named as a committee.
    expect($result)->toContain('id="s_c1"', 'id="s_c2"', 'Committee 2', 'id="s_c3"', 'Committee 3')
        ->not->toContain('All Committees', 's_c4', 's_c7');
});

it('generates a control with a position', function () {
    $result = $this->shortcode->generateControl(['position' => 'bottom']);

    expect($result)->toStartWith('<div class="confur-control"><div class="confur-buttons">')
        ->not->toContain('id="buttons"')
        ->toContain(
            '<span id="bottomSaveState"></span>',
            '<span id="bottomSaveTime"></span>',
            'id="bottomSubmit"',
            'id="bottomFinish"',
            'Save Draft',
            'Save Complete',
            'disabled',
        )
        ->and(strpos($result, 'id="bottomSaveState"'))->toBeGreaterThan(strpos($result, 'id="bottomFinish"'))
        ->and(strpos($result, 'id="bottomSaveTime"'))->toBeGreaterThan(strpos($result, 'id="bottomSaveState"'));
});

it('puts a hidden Start button in the control for the answer script to show', function () {
    $result = $this->shortcode->generateControl(['position' => 'top']);

    // Hidden by an inline style, which theme CSS on .submit cannot undo
    // the way it could the hidden attribute.
    expect($result)->toContain(
        '<button type="button" class="submit start-answers" id="topStart" data-confur-start="control" style="display: none;">Start</button>'
    )
        ->and(strpos($result, 'id="topStart"'))->toBeLessThan(strpos($result, 'id="topSubmit"'));
});

it('generates a Start button the answer script looks for', function () {
    // WordPress passes '' when the shortcode has no attributes.
    $result = $this->shortcode->generateStartButton('');

    expect($result)->toBe(
        '<div id="start"><button type="button" class="submit start-answers" id="startAnswers">Start</button></div>'
    );
});

it('labels the Start button from its attribute, escaped', function () {
    expect($this->shortcode->generateStartButton(['label' => 'Begin answering']))
        ->toContain('>Begin answering</button>');

    expect($this->shortcode->generateStartButton(['label' => '<b>Go</b>']))
        ->not->toContain('<b>');

    expect($this->shortcode->generateStartButton(['label' => '   ']))
        ->toContain('>Start</button>');
});

it('sanitizes attributes in the answer field', function () {
    $this->answerRepositoryMock
        ->shouldReceive('getValue')
        ->once()
        ->andReturn('');

    $result = $this->shortcode->generateAnswerField([
        'committee' => '1<script>',
        'question' => '2"><script>alert("xss")</script>'
    ]);

    expect($result)->not->toContain('<script>');
});

it('handles empty attributes gracefully', function () {
    $this->answerRepositoryMock
        ->shouldReceive('getValue')
        ->with('c_a')
        ->once()
        ->andReturn('');

    $result = $this->shortcode->generateAnswerField([]);

    expect($result)->toContain('name="c_a"');
});

it('processes shortcodes in question content', function () {
    $content = '[some_shortcode]Content[/some_shortcode]';

    $result = $this->shortcode->generateQuestion(
        ['number' => '1', 'committee' => '1'],
        $content
    );

    // do_shortcode() either processes it (WordPress) or returns as-is (mocked)
    expect($result)->toContain('<h3 id="c1_q1">', 'Content');
});

it('trims whitespace from attributes', function () {
    $result = $this->shortcode->generateQuestion(
        ['number' => '  5  ', 'committee' => '  2  '],
        'Question content'
    );

    expect($result)->toContain('id="c2_q5"')
        ->not->toContain('c  2  _q  5  ');
});
