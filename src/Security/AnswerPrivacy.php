<?php

namespace Confur\Security;

use Confur\Config\Constants;
use WP_Query;

/**
 * Keeps answer pages' slugs from being listed anywhere public.
 *
 * An answer page's slug is its credential (see AnswerAPI): whoever has it can
 * read the page and save over its answers. So WordPress must never hand slugs
 * out. Left alone it does, because the post type is public: the REST posts
 * controller lists them, the core sitemap lists them, ?post_type=answer lists
 * them and its feed links them, ?post_type=answer&p=<id> redirects a
 * sequential id to its permalink, the 404 "did you mean" redirect completes a
 * slug from any prefix, and next/previous links point at neighbouring answers.
 *
 * Opening one page by its full slug still works, which is the only access the
 * model allows. Admins work with answers in wp-admin, which none of this
 * touches.
 *
 * Registered from confur.php as soon as the plugin file loads — not from
 * Plugin::init(), which waits on Unity — so the guards hold even when the
 * rest of Confur fails to boot.
 */
final class AnswerPrivacy
{
    /** Query vars that name a single answer by its slug. */
    private const SLUG_VARS = ['name', Constants::ANSWER_CUSTOM_TYPE];

    public static function register(): void
    {
        $self = new self();

        // Last, so no later registration args can turn REST back on.
        add_filter('register_post_type_args', [$self, 'filterPostTypeArgs'], PHP_INT_MAX, 2);
        // And if something flips the flag after registration, drop the routes.
        add_filter('rest_endpoints', [$self, 'removeRestEndpoints'], PHP_INT_MAX);

        add_filter('wp_sitemaps_post_types', [$self, 'removeFromSitemaps']);
        add_action('pre_get_posts', [$self, 'blockListings']);
        add_filter('redirect_canonical', [$self, 'blockSlugRevealingRedirects'], 10, 2);
        add_filter('get_previous_post_where', [$self, 'noAdjacentAnswers'], 10, 5);
        add_filter('get_next_post_where', [$self, 'noAdjacentAnswers'], 10, 5);
    }

    /**
     * No REST for answers: /wp/v2/answer lists every slug to anyone.
     * Confur's own answer/v1 and confur/v1 routes are separate and unaffected.
     *
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    public function filterPostTypeArgs(array $args, string $postType): array
    {
        if ($postType === Constants::ANSWER_CUSTOM_TYPE) {
            $args['show_in_rest'] = false;
        }

        return $args;
    }

    /**
     * @param array<string, mixed> $endpoints
     * @return array<string, mixed>
     */
    public function removeRestEndpoints(array $endpoints): array
    {
        $prefix = '/wp/v2/' . Constants::ANSWER_CUSTOM_TYPE;

        foreach (array_keys($endpoints) as $route) {
            if ($route === $prefix || str_starts_with($route, $prefix . '/')) {
                unset($endpoints[$route]);
            }
        }

        return $endpoints;
    }

    /**
     * @param array<string, mixed> $postTypes
     * @return array<string, mixed>
     */
    public function removeFromSitemaps(array $postTypes): array
    {
        unset($postTypes[Constants::ANSWER_CUSTOM_TYPE]);

        return $postTypes;
    }

    /**
     * A front-end main query for answers that does not name one by slug —
     * a listing, a feed, or a lookup by id — finds nothing.
     *
     * Only the main query: the plugin's own get_posts() calls (the progress
     * table, duplicate detection) run through pre_get_posts too.
     */
    public function blockListings(WP_Query $query): void
    {
        if (is_admin() || !$query->is_main_query() || !self::asksForAnswers($query)) {
            return;
        }

        foreach (self::SLUG_VARS as $var) {
            if ((string) $query->get($var) !== '') {
                return;
            }
        }

        $query->set('post__in', [0]);
    }

    /**
     * Stop a redirect onto an answer page unless the request already carried
     * that page's full slug. Covers the 404 guesser, which completes a slug
     * from any prefix, and ?p=<id>, which turns a sequential id into one.
     */
    public function blockSlugRevealingRedirects(mixed $redirectUrl, mixed $requestedUrl): mixed
    {
        if (!is_string($redirectUrl) || $redirectUrl === '') {
            return $redirectUrl;
        }

        $postId = url_to_postid($redirectUrl);
        $post = $postId > 0 ? get_post($postId) : null;

        if ($post === null || $post->post_type !== Constants::ANSWER_CUSTOM_TYPE) {
            return $redirectUrl;
        }

        $slug = $post->post_name;

        if ($slug !== '' && is_string($requestedUrl) && str_contains($requestedUrl, $slug)) {
            return $redirectUrl;
        }

        return false;
    }

    /**
     * Previous/next links (themes' post navigation and the rel=prev/next head
     * links) never point from one answer to another.
     */
    public function noAdjacentAnswers(
        string $where,
        mixed $inSameTerm = false,
        mixed $excludedTerms = '',
        mixed $taxonomy = '',
        mixed $post = null
    ): string {
        $postType = is_object($post) ? ($post->post_type ?? '') : get_post_type();

        return $postType === Constants::ANSWER_CUSTOM_TYPE ? 'WHERE 1=0' : $where;
    }

    private static function asksForAnswers(WP_Query $query): bool
    {
        $postType = $query->get('post_type');

        return is_array($postType)
            ? in_array(Constants::ANSWER_CUSTOM_TYPE, $postType, true)
            : $postType === Constants::ANSWER_CUSTOM_TYPE;
    }
}
