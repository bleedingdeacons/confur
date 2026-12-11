<?php

namespace Tests\Unit\Shortcodes;

use BleedingDeacons\WpMocks\WpState;
use Confur\Services\ShortcodeService;
use Confur\Shortcodes\ConceptShortcode;
use Confur\Shortcodes\ProgrammeText;
use Confur\Shortcodes\ResponsibilityPledgeShortcode;
use Confur\Shortcodes\StepShortcode;
use Confur\Shortcodes\TraditionShortcode;

covers(StepShortcode::class);
covers(TraditionShortcode::class);
covers(ConceptShortcode::class);
covers(ProgrammeText::class);

it('renders a valid step number', function () {
    $out = (new StepShortcode())->render(['number' => ' 3 ']);
    expect($out)->toContain('Step 3.', 'en_step3.pdf');
});

it('rejects an unknown step number', function () {
    expect((new StepShortcode())->render(['number' => '99']))->toBe('')
        ->and((new StepShortcode())->render([]))->toBe('');
});

it('renders a valid tradition number', function () {
    $out = (new TraditionShortcode())->render(['number' => '1']);
    expect($out)->toContain('Tradition 1.', 'en_tradition1.pdf');
});

it('rejects an unknown tradition number', function () {
    expect((new TraditionShortcode())->render(['number' => '0']))->toBe('');
});

it('renders a valid concept number', function () {
    $out = (new ConceptShortcode())->render(['number' => ' 5 ']);
    expect($out)->toContain('Concept 5.', 'Right of Appeal', 'smf-195_the_twelve_concepts_of_aa_long_form.pdf')
        ->and($out)->toContain('Concept 5. “Throughout our structure,')
        ->and($out)->toContain('careful consideration.” ');
});

it('rejects an unknown concept number', function () {
    expect((new ConceptShortcode())->render(['number' => '13']))->toBe('')
        ->and((new ConceptShortcode())->render([]))->toBe('');
});

it('wraps each in a span with a shared class and its own', function (object $shortcode, string $class) {
    $out = $shortcode->render(['number' => '1']);

    expect($out)->toStartWith('<span class="confur-programme ' . $class . '">')
        ->toEndWith('</a></span>');
})->with([
    'step' => [fn () => new StepShortcode(), 'confur-step'],
    'tradition' => [fn () => new TraditionShortcode(), 'confur-tradition'],
    'concept' => [fn () => new ConceptShortcode(), 'confur-concept'],
]);

it('enqueues the built-in style only when one renders', function () {
    (new StepShortcode())->render(['number' => '99']);
    expect(WpState::$enqueued)->toBe([]);

    (new ConceptShortcode())->render(['number' => '2']);
    expect(WpState::$enqueued)->toBe([['fn' => 'wp_enqueue_style', 'handle' => ProgrammeText::STYLE_HANDLE]]);
});

it('registers the built-in style with the shortcodes', function () {
    (new ShortcodeService())->registerShortcodes();

    expect(WpState::$enqueued)->toContain(
        ['fn' => 'wp_register_style', 'handle' => ProgrammeText::STYLE_HANDLE],
        ['fn' => 'wp_add_inline_style', 'handle' => ProgrammeText::STYLE_HANDLE]
    );
});

it('gives the built-in style 5px below and no specificity', function () {
    expect(ProgrammeText::CSS)->toBe(':where(.confur-programme){display:block;margin-bottom:5px}');
});
