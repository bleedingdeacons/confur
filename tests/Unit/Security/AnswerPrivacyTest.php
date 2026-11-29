<?php

declare(strict_types=1);

namespace Tests\Unit\Security;

use BleedingDeacons\WpMocks\WpState;
use Confur\Config\Constants;
use Confur\Security\AnswerPrivacy;
use WP_Query;

/*
 * An answer page's slug is its credential, so nothing public may list one.
 * Each guard is driven directly; register() is checked against Brain Monkey's
 * hook store.
 */

covers(AnswerPrivacy::class);

function frontEndAnswerQuery(array $vars): WP_Query
{
    WpState::$isAdmin = false;

    return new WP_Query(['post_type' => Constants::ANSWER_CUSTOM_TYPE] + $vars);
}

it('registers every guard', function () {
    AnswerPrivacy::register();

    $this->assertFilterAdded('register_post_type_args');
    $this->assertFilterAdded('rest_endpoints');
    $this->assertFilterAdded('wp_sitemaps_post_types');
    $this->assertActionAdded('pre_get_posts');
    $this->assertFilterAdded('redirect_canonical');
    $this->assertFilterAdded('get_previous_post_where');
    $this->assertFilterAdded('get_next_post_where');
});

describe('REST', function () {
    it('turns REST off for answers whatever the registration asked for', function () {
        $args = (new AnswerPrivacy())->filterPostTypeArgs(['show_in_rest' => true, 'public' => true], 'answer');

        expect($args['show_in_rest'])->toBeFalse()
            ->and($args['public'])->toBeTrue();
    });

    it("leaves other post types' REST alone", function () {
        $args = (new AnswerPrivacy())->filterPostTypeArgs(['show_in_rest' => true], 'tsml_group');

        expect($args['show_in_rest'])->toBeTrue();
    });

    it("drops the answer posts routes but keeps Confur's own and look-alikes", function () {
        $endpoints = (new AnswerPrivacy())->removeRestEndpoints([
            '/wp/v2/answer' => [],
            '/wp/v2/answer/(?P<id>[\d]+)' => [],
            '/wp/v2/answer/(?P<parent>[\d]+)/revisions' => [],
            '/wp/v2/answers-other' => [],
            '/wp/v2/posts' => [],
            '/answer/v1/status/(?P<n>[a-zA-Z0-9_-]+)' => [],
            '/confur/v1/answers/(?P<slug>[a-zA-Z0-9_-]+)' => [],
        ]);

        expect(array_keys($endpoints))->toBe([
            '/wp/v2/answers-other',
            '/wp/v2/posts',
            '/answer/v1/status/(?P<n>[a-zA-Z0-9_-]+)',
            '/confur/v1/answers/(?P<slug>[a-zA-Z0-9_-]+)',
        ]);
    });
});

it('takes answers out of the sitemap', function () {
    $types = (new AnswerPrivacy())->removeFromSitemaps(['post' => 1, 'page' => 2, 'answer' => 3]);

    expect(array_keys($types))->toBe(['post', 'page']);
});

describe('front-end listings', function () {
    it('finds nothing for a listing, a feed or a lookup by id', function (array $vars) {
        $query = frontEndAnswerQuery($vars);

        (new AnswerPrivacy())->blockListings($query);

        expect($query->get('post__in'))->toBe([0]);
    })->with([
        'listing' => [[]],
        'feed'    => [['feed' => 'rss2']],
        'by id'   => [['p' => 42]],
    ]);

    it('blocks a listing that asks for answers among other types', function () {
        WpState::$isAdmin = false;
        $query = new WP_Query(['post_type' => ['post', Constants::ANSWER_CUSTOM_TYPE]]);

        (new AnswerPrivacy())->blockListings($query);

        expect($query->get('post__in'))->toBe([0]);
    });

    it('still opens one answer by its slug', function (string $var) {
        $query = frontEndAnswerQuery([$var => 'a1b2c3d4e5f6a7b8-monday-group']);

        (new AnswerPrivacy())->blockListings($query);

        expect($query->get('post__in'))->toBe('');
    })->with(['name', 'answer']);

    it('leaves wp-admin alone', function () {
        $query = frontEndAnswerQuery([]);
        WpState::$isAdmin = true;

        (new AnswerPrivacy())->blockListings($query);

        expect($query->get('post__in'))->toBe('');
    });

    // The plugin's own get_posts() calls run through pre_get_posts too.
    it('leaves secondary queries alone', function () {
        $query = frontEndAnswerQuery([]);
        $query->isMainQuery = false;

        (new AnswerPrivacy())->blockListings($query);

        expect($query->get('post__in'))->toBe('');
    });

    it('leaves other post types alone', function () {
        WpState::$isAdmin = false;
        $query = new WP_Query(['post_type' => 'post']);

        (new AnswerPrivacy())->blockListings($query);

        expect($query->get('post__in'))->toBe('');
    });
});

describe('redirects', function () {
    beforeEach(function () {
        $answer = $this->makePost(7, 'Answers from Monday', 'publish', Constants::ANSWER_CUSTOM_TYPE);
        $answer->post_name = 'a1b2c3d4e5f6a7b8-monday-group';
        $this->makePost(8, 'A page', 'publish', 'page');
    });

    it('refuses a redirect that would reveal an answer slug', function (string $requested) {
        expect((new AnswerPrivacy())->blockSlugRevealingRedirects('https://example.test/?p=7', $requested))
            ->toBeFalse();
    })->with([
        '404 guess from a prefix' => ['https://example.test/answer/a1/'],
        'lookup by id'            => ['https://example.test/?post_type=answer&p=7'],
    ]);

    it('allows a redirect when the request already had the full slug', function () {
        $url = 'https://example.test/?p=7';

        expect((new AnswerPrivacy())->blockSlugRevealingRedirects($url, 'https://example.test/answer/a1b2c3d4e5f6a7b8-monday-group'))
            ->toBe($url);
    });

    it('leaves redirects to anything else alone', function (string $url) {
        expect((new AnswerPrivacy())->blockSlugRevealingRedirects($url, 'https://example.test/a-pa'))
            ->toBe($url);
    })->with([
        'another post type' => ['https://example.test/?p=8'],
        'unknown url'       => ['https://example.test/somewhere/'],
    ]);

    it('passes through a redirect WordPress already cancelled', function () {
        expect((new AnswerPrivacy())->blockSlugRevealingRedirects(false, 'https://example.test/x'))
            ->toBeFalse();
    });
});

it('gives an answer no previous or next post', function () {
    $answer = $this->makePost(7, 'Answers', 'publish', Constants::ANSWER_CUSTOM_TYPE);

    expect((new AnswerPrivacy())->noAdjacentAnswers("WHERE p.post_date < '2026'", false, '', 'category', $answer))
        ->toBe('WHERE 1=0');
});

it('leaves other posts\' previous and next links alone', function () {
    $post = $this->makePost(8, 'A post');
    $where = "WHERE p.post_date < '2026'";

    expect((new AnswerPrivacy())->noAdjacentAnswers($where, false, '', 'category', $post))->toBe($where);
});
