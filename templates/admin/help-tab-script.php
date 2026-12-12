<?php
/**
 * Opens the guide in its own tab when Help is clicked in the menu. Printed in
 * the admin footer by HelpPage::printHelpTabScript().
 *
 * @var string $pageSlug The Help menu item's page slug.
 * @var string $helpUrl The user guide.
 * @var string $adminWindow Window name for this tab; the guide's back button looks for it.
 * @var string $helpWindow Window name for the guide's tab.
 */

?>
<script>
    (function () {
        var link = document.querySelector('a[href*="page=<?php echo esc_js($pageSlug); ?>"]');
        if (!link) return;
        link.addEventListener('click', function (e) {
            e.preventDefault();
            window.name = '<?php echo esc_js($adminWindow); ?>';
            var helpUrl = '<?php echo esc_js($helpUrl); ?>' + '?back=' + encodeURIComponent(window.location.href);
            var existing = window.open('', '<?php echo esc_js($helpWindow); ?>');
            if (!existing) {
                // A popup blocker refused the tab, and the click is already
                // cancelled: open the guide here rather than do nothing.
                window.location.href = helpUrl;
                return;
            }
            try {
                if (existing.location.href && existing.location.href !== 'about:blank') {
                    existing.focus();
                    return;
                }
            } catch (ex) {}
            existing.location.href = helpUrl;
        });
    })();
</script>
