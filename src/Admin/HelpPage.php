<?php

namespace Confur\Admin;

/**
 * Questions for Conference → Help: opens the user guide (assets/docs/confur.html).
 *
 * Works as Amber's Help does. The click is intercepted and the guide opens in
 * a tab of its own, reused on later clicks, with the admin page's URL passed
 * as ?back=. The guide's back button then returns to the admin tab by its
 * window name, so that page keeps its scroll position.
 */
class HelpPage
{
    public const PAGE_SLUG = 'confur-help';

    /** As the menu itself and Results: anyone who sees the menu sees Help. */
    private const CAPABILITY = 'read';

    /** Window name given to the admin tab, which the guide's back button looks for. */
    private const ADMIN_WINDOW = 'confur-admin';

    /** Window name the guide opens under, so repeat clicks reuse its tab. */
    private const HELP_WINDOW = 'confur-help';

    public function init(): void
    {
        if (!is_admin()) {
            return;
        }

        // Late, so Help is the last item.
        add_action('admin_menu', [$this, 'addAdminMenu'], 999);
        add_action('admin_footer', [$this, 'printHelpTabScript']);
    }

    public function addAdminMenu(): void
    {
        add_submenu_page(
            'confur',
            'Help',
            'Help',
            self::CAPABILITY,
            self::PAGE_SLUG,
            [$this, 'renderAdminPage']
        );
    }

    /**
     * Shown only when the click is not intercepted (no JavaScript, or the
     * address opened directly).
     */
    public function renderAdminPage(): void
    {
        Template::render('admin/help', ['helpUrl' => self::helpUrl()]);
    }

    /** admin_footer, on every admin screen: the menu item is on all of them. */
    public function printHelpTabScript(): void
    {
        Template::render('admin/help-tab-script', [
            'pageSlug' => self::PAGE_SLUG,
            'helpUrl' => self::helpUrl(),
            'adminWindow' => self::ADMIN_WINDOW,
            'helpWindow' => self::HELP_WINDOW,
        ]);
    }

    private static function helpUrl(): string
    {
        return CONFUR_PLUGIN_URL . 'assets/docs/confur.html';
    }
}
