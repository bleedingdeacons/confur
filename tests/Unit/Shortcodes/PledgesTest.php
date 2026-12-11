<?php

namespace Tests\Unit\Shortcodes;

use Confur\Shortcodes\ConceptShortcode;
use Confur\Shortcodes\ResponsibilityPledgeShortcode;
use Confur\Shortcodes\StepShortcode;
use Confur\Shortcodes\TraditionShortcode;

covers(StepShortcode::class);
covers(TraditionShortcode::class);
covers(ConceptShortcode::class);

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
        ->and($out)->toStartWith('Concept 5. “Throughout our structure,')
        ->and($out)->toContain('careful consideration.” ');
});

it('rejects an unknown concept number', function () {
    expect((new ConceptShortcode())->render(['number' => '13']))->toBe('')
        ->and((new ConceptShortcode())->render([]))->toBe('');
});
