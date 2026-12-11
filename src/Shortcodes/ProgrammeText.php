<?php

namespace Confur\Shortcodes;

/**
 * The wrapper around a rendered Step, Tradition or Concept.
 *
 * Each one is wrapped in a span carrying two classes: confur-programme, shared
 * by all three, and confur-step, confur-tradition or confur-concept. A span
 * keeps the markup valid inside the paragraph wpautop puts around a shortcode
 * on its own line, and the built-in style makes it a block with 5px below it.
 *
 * That style is wrapped in :where(), which gives it zero specificity, so any
 * rule a theme or Divi's custom CSS writes for these classes overrides it
 * without needing !important. For example:
 *
 *     .confur-programme { margin-bottom: 12px; }
 *     .confur-concept { margin-bottom: 0; }
 */
final class ProgrammeText
{
    public const STYLE_HANDLE = 'confur-programme';

    public const CLASS_NAME = 'confur-programme';

    public const CSS = ':where(.confur-programme){display:block;margin-bottom:5px}';

    /**
     * Register the built-in style. It is only printed on a page that renders
     * a Step, Tradition or Concept, which enqueues it.
     */
    public static function registerStyle(): void
    {
        wp_register_style(self::STYLE_HANDLE, false, [], CONFUR_VERSION);
        wp_add_inline_style(self::STYLE_HANDLE, self::CSS);
    }

    /**
     * Wrap rendered text in its classed span, and enqueue the built-in style.
     *
     * @param string $kind step, tradition or concept
     * @param string $html The rendered text
     * @return string The wrapped HTML
     */
    public static function wrap(string $kind, string $html): string
    {
        wp_enqueue_style(self::STYLE_HANDLE);

        return sprintf(
            '<span class="%s %s">%s</span>',
            self::CLASS_NAME,
            esc_attr('confur-' . $kind),
            $html
        );
    }
}
