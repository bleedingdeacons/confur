<?php

namespace Tests\Unit\Admin;

use BleedingDeacons\WpMocks\WpState;
use Brain\Monkey\Functions;
use Confur\Admin\HelpPage;

covers(HelpPage::class);

const GUIDE = __DIR__ . '/../../../assets/docs/confur.html';

function helpPageOutput(string $method): string
{
    ob_start();
    (new HelpPage())->$method();

    return (string) ob_get_clean();
}

it('adds its menu item and script in the admin only', function () {
    Functions\when('is_admin')->justReturn(false);
    (new HelpPage())->init();
    $this->assertActionNotAdded('admin_footer');

    Functions\when('is_admin')->justReturn(true);
    (new HelpPage())->init();
    $this->assertActionAdded('admin_menu');
    $this->assertActionAdded('admin_footer');
});

it('adds Help to the Confur menu for everyone who sees the menu', function () {
    (new HelpPage())->addAdminMenu();

    $help = array_values(array_filter(
        WpState::$menus,
        static fn (array $menu): bool => $menu['slug'] === HelpPage::PAGE_SLUG
    ));

    expect($help)->toHaveCount(1)
        ->and($help[0]['parent'])->toBe('confur')
        ->and($help[0]['title'])->toBe('Help')
        ->and($help[0]['cap'])->toBe('read');
});

it('links to the guide when the click is not intercepted', function () {
    expect(helpPageOutput('renderAdminPage'))->toContain('plugins/confur/assets/docs/confur.html');
});

it('opens the guide in its own tab, or in place if the tab is blocked', function () {
    expect(helpPageOutput('printHelpTabScript'))
        ->toContain('page=confur-help')
        ->toContain('assets/docs/confur.html')
        ->toContain("window.name = 'confur-admin'")
        ->toContain('if (!existing) {')
        ->toContain('window.location.href = helpUrl;');
});

// The guide shows the Status screen's badges, so they have to look the same.
it('shows the status badges in the Status screen\'s colours', function (string $class) {
    $colours = static function (string $css) use ($class): array {
        preg_match('/\.' . $class . '\s*\{([^}]*)\}/', $css, $rule);
        preg_match_all('/(?<![-\w])(background|color):\s*(#\w+)/', $rule[1] ?? '', $found);

        return array_combine($found[1], $found[2]);
    };

    $screen = $colours((string) file_get_contents(__DIR__ . '/../../../assets/admin/status.css'));

    expect($screen)->toHaveCount(2)
        ->and($colours((string) file_get_contents(GUIDE)))->toBe($screen);
})->with(['status-completed', 'status-draft', 'status-not-started', 'status-unregistered', 'status-cancelled', 'duplicate-indicator']);

// The guide is a static file, so nothing else catches a renamed section or a
// back button that looks for the wrong tab.
it('ships a guide whose links all lead somewhere', function () {
    $guide = (string) file_get_contents(GUIDE);

    preg_match_all('/<section id="([^"]+)"/', $guide, $sections);
    preg_match_all('/href="#([^"]+)"/', $guide, $links);

    expect($sections[1])->not->toBeEmpty()
        ->and(array_values(array_diff($links[1], $sections[1])))->toBe([])
        ->and(array_values(array_diff($sections[1], $links[1])))->toBe([])
        ->and($guide)->toContain("window.open('', 'confur-admin')");
});
