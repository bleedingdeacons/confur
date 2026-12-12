<?php

namespace Confur;

use Confur\Cli\MigrateDatesCommand;
use Unity\Core\Interfaces\Container;
use Confur\Config\ConfurSettings;
use Confur\Services\AssetService;
use Confur\Services\ShortcodeService;
use Confur\Handlers\AnswerHandler;
use Confur\API\AnswerAPI;
use Confur\Admin\StatusAdminPage;
use Confur\Admin\ResultAdminPage;
use Confur\Admin\ConfurSettingsAdminPage;
use Confur\Admin\EmailTemplateAdminPage;
use Confur\Admin\QuestionSetAdminPage;
use Confur\Admin\AnswerAdmin;
use Confur\Admin\ConfurHeadsUp;
use Confur\Admin\HelpPage;
use Confur\Logger\HasLogger;

/**
 * Main plugin class
 */
class Plugin
{
    use HasLogger;

    private const LIST_ANSWERS_TITLE = 'List Answers';
    private const LIST_ANSWERS_SLUG = 'edit.php?post_type=answer';

    private AssetService $assetService;
    private ShortcodeService $shortcodeService;
    private AnswerHandler $answerHandler;
    private AnswerAPI $answerAPI;
    private StatusAdminPage $answerAdminPage;
    private ResultAdminPage $reportingAdminPage;
    private ConfurSettingsAdminPage $confurSettingsAdminPage;
    private EmailTemplateAdminPage $emailTemplateAdminPage;
    private QuestionSetAdminPage $questionSetAdminPage;
    private ConfurHeadsUp $confurHeadsUp;
    private HelpPage $helpPage;

    /**
     * Initialize the plugin
     *
     * @param Container|null $unity Unity's container, from unity/loaded. The
     *                              Status page resolves groups from it.
     */
    public function init(?Container $unity = null): void
    {
        try {
            // Initialize email settings with defaults
            try {
                ConfurSettings::initialize();
            } catch (\Exception $e) {
                self::logWarning('Email settings could not be initialised', self::exceptionContext($e));
                // Continue execution - email settings are not critical for basic functionality
            }

            // Initialize services
            try {
                $this->assetService = new AssetService();
                $this->shortcodeService = new ShortcodeService();
                $this->answerHandler = new AnswerHandler();
                $this->answerAPI = new AnswerAPI();
                $this->confurHeadsUp = new ConfurHeadsUp();
                $this->answerAdminPage = new StatusAdminPage($unity);
                $this->reportingAdminPage = new ResultAdminPage();
                $this->confurSettingsAdminPage = new ConfurSettingsAdminPage();
                $this->emailTemplateAdminPage = new EmailTemplateAdminPage();
                $this->questionSetAdminPage = new QuestionSetAdminPage();
                $this->helpPage = new HelpPage();
                // Registers its own admin hooks in the constructor.
                new AnswerAdmin();
            } catch (\Exception $e) {
                throw new \Exception('Failed to initialize plugin services: ' . $e->getMessage(), 0, $e);
            }

            // Register hooks
            $this->registerHooks();
        } catch (\Exception $e) {
            // Not logged here: confur.php catches the rethrow and logs it.

            // Show admin notice
            if (is_admin()) {
                add_action('admin_notices', function () use ($e) {
                    $message = sprintf(
                        '<strong>Confur Plugin:</strong> Initialization failed. %s',
                        esc_html($e->getMessage())
                    );
                    echo '<div class="notice notice-error is-dismissible"><p>' . $message . '</p></div>';
                });
            }

            throw $e;
        }
    }

    /**
     * Register WordPress hooks
     */
    private function registerHooks(): void
    {
        try {
            // Asset hooks
            add_action('wp_enqueue_scripts', [$this->assetService, 'enqueueScripts']);

            // Shortcode hooks
            add_action('init', [$this->shortcodeService, 'registerShortcodes']);

            // Registration form. Answers are saved through the REST API
            // (AnswerAPI), registered below.
            add_action('daf_after_insert_post', [$this->answerHandler, 'handleRegistration'], 10, 2);

            // REST API hooks
            add_action('rest_api_init', [$this->answerAPI, 'registerRoutes']);

            // WP-CLI commands, only when running under WP-CLI.
            if (defined('WP_CLI') && \WP_CLI) {
                \WP_CLI::add_command('confur migrate-dates', new MigrateDatesCommand());
            }

            // Register Confur parent menu
            add_action('admin_menu', [$this, 'registerConfurMenu'], 5);

            // Admin page hooks
            try {
                $this->confurHeadsUp->init();
                $this->answerAdminPage->init();
                $this->reportingAdminPage->init();
                $this->confurSettingsAdminPage->init();
                $this->emailTemplateAdminPage->init();
                $this->questionSetAdminPage->init();
                $this->helpPage->init();
            } catch (\Exception $e) {
                self::logError('Admin pages could not be initialised', self::exceptionContext($e, true));
                // Continue - admin pages are not critical for front-end functionality
            }

            // SEO - Exclude answer post type from search engines
            add_action('init', [$this, 'modifyAnswerPostType'], 99);

            // Divi compatibility - disable custom shortcodes when Visual Builder is active
            add_action('init', [$this, 'maybeDisableShortcodesForDivi'], 20);
        } catch (\Exception $e) {
            // Logged in confur.php, where init()'s rethrow ends up.
            throw $e;
        }
    }

    /**
     * Register the Confur parent admin menu
     */
    public function registerConfurMenu(): void
    {
        add_menu_page(
            'Questions for Conference',                    // Page title
            'Questions for Conference',                    // Menu title
            'read',                                        // Capability
            'confur',                                      // Menu slug
            '__return_null',                               // No callback needed
            'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIGhlaWdodD0iMjRweCIgdmlld0JveD0iMCAtOTYwIDk2MCA5NjAiIHdpZHRoPSIyNHB4IiBmaWxsPSJibGFjayI+PHBhdGggZD0iTTg4MC04MCBMNzIwLTI0MEgzMjBxLTMzIDAtNTYuNS0yMy41VDI0MC0zMjB2LTQwaDQ0MHEzMyAwIDU2LjUtMjMuNVQ3NjAtNDQwdi0yODBoNDBxMzMgMCA1Ni41IDIzLjVUODgwLTY0MHY1NjBaTTE2MC00NzNsNDctNDdoMzkzdi0yODBIMTYwdjMyN1pNODAtMjgwdi01MjBxMC0zMyAyMy41LTU2LjVUMTYwLTg4MGg0NDBxMzMgMCA1Ni41IDIzLjVUNjgwLTgwMHYyODBxMCAzMy0yMy41IDU2LjVUNjAwLTQ0MEgyNDBMODAtMjgwWm04MC0yNDB2LTI4MCAyODBaIi8+PC9zdmc+',
            30                                             // Position
        );

        // Add "List Answers" submenu item
        add_submenu_page(
            'confur',                                      // Parent slug
            'List Answers',                                // Page title
            self::LIST_ANSWERS_TITLE,                      // Menu title
            'edit_answers',                                // Capability
            self::LIST_ANSWERS_SLUG                        // Menu slug (URL)
        );

        add_action('admin_menu', [$this, 'removeDuplicateMenuItems'], 999);
    }

    /**
     * Take out the items WordPress adds to the Confur menu by itself:
     * - "Questions for Conference", which repeats the parent;
     * - "All Answers", which the answer post type adds because its ACF
     *   settings put it under this menu. It opens the same screen as
     *   "List Answers".
     *
     * Not remove_submenu_page(): it goes by slug and takes the first match,
     * which would be List Answers.
     */
    public function removeDuplicateMenuItems(): void
    {
        global $submenu;

        foreach ($submenu['confur'] ?? [] as $key => $item) {
            $slug = $item[2] ?? '';
            $repeatsParent = $slug === 'confur';
            $repeatsListAnswers = $slug === self::LIST_ANSWERS_SLUG && $item[0] !== self::LIST_ANSWERS_TITLE;

            if ($repeatsParent || $repeatsListAnswers) {
                unset($submenu['confur'][$key]);
            }
        }
    }

    /**
     * Modify answer post type to exclude from SEO while keeping it publicly accessible
     */
    public function modifyAnswerPostType(): void
    {
        try {
            global $wp_post_types;

            if (isset($wp_post_types['answer'])) {
                //$wp_post_types['answer']->public = false;
                $wp_post_types['answer']->publicly_queryable = true;
                $wp_post_types['answer']->exclude_from_search = true;
            }
        } catch (\Exception $e) {
            self::logWarning('Answer post type could not be excluded from search', self::exceptionContext($e));
            // Don't throw - this is not critical
        }
    }

    /**
     * Disable custom shortcodes when Divi Visual Builder is active to prevent rendering issues
     */
    public function maybeDisableShortcodesForDivi(): void
    {
        try {
            // Check if Visual Builder is active (either via et_fb parameter or function_exists check)
            $is_visual_builder = isset($_GET['et_fb']) || (function_exists('et_fb_is_enabled') && et_fb_is_enabled());

            if (!$is_visual_builder) {
                return;
            }

            // Read from ShortcodeService so this can't drift from what is
            // registered. The hand-kept list here had drifted: it named
            // answer_field, custom_form, open_blank and link_email, none of
            // which exist, and so left answer, configure_form, open_new_link
            // and open_email active under the builder.
            foreach (ShortcodeService::TAGS as $shortcode) {
                try {
                    remove_shortcode($shortcode);
                } catch (\Exception $e) {
                    self::logWarning('Shortcode could not be removed for the Divi builder', ['shortcode' => $shortcode] + self::exceptionContext($e));
                    // Continue with other shortcodes
                }
            }
        } catch (\Exception $e) {
            self::logWarning('Shortcodes could not be disabled for the Divi builder', self::exceptionContext($e));
            // Don't throw - this is not critical for functionality
        }
    }

    /**
     * Run on plugin activation
     *
     * Register this with: register_activation_hook(__FILE__, [Plugin::class, 'activate']);
     */
    public static function activate(): void
    {
        $admin = get_role('administrator');
        if (!$admin) {
            return;
        }

        $capabilities = [
            'edit_answer',
            'read_answer',
            'delete_answer',
            'edit_answers',
            'edit_others_answers',
            'publish_answers',
            'read_private_answers',
            'delete_answers',
            'delete_private_answers',
            'delete_published_answers',
            'delete_others_answers',
            'edit_private_answers',
            'edit_published_answers',
            'create_answers',
        ];

        foreach ($capabilities as $cap) {
            $admin->add_cap($cap);
        }
    }
}
