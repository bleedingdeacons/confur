<?php

namespace Tests\Unit\Services;

use BleedingDeacons\WpMocks\WpState;
use Brain\Monkey\Functions;
use Confur\Config\Settings;
use Confur\Services\Mailer;

covers(Mailer::class);

beforeEach(function () {
    WpState::$options = [
        'confur_email_templates' => [
            'RegistrationConfirmation' => ['subject' => 'Confirmed', 'body' => 'Hello {{MeetingName}} {{Url}} {{AllocationNotice}} {{RegistrationStatus}}'],
            'AnswersComplete' => ['subject' => 'Done', 'body' => 'Thanks {{MeetingName}}'],
            'RegistrationBlocked' => ['subject' => 'Blocked', 'body' => 'You are blocked'],
        ],
    ];
    WpState::$mail = [];

    $this->mailer = new Mailer(new Settings(
        registrationReplyEmail: 'reply@example.org',
        supportEmail: 'support@example.org',
        senderName: 'Example Intergroup',
    ));

    $this->lastMail = fn (): array => end(WpState::$mail) ?: [];
});

it('sends HTML from the given address, blind-copied to support', function () {
    expect($this->mailer->send('a@b.com', 'from@b.com', 'Sub', '<p>Body</p>'))->toBeTrue();

    $sent = ($this->lastMail)();
    expect($sent['to'])->toBe('a@b.com')
        ->and($sent['headers'])->toContain('Content-Type: text/html; charset=UTF-8', 'Bcc: support@example.org', 'From: Example Intergroup <from@b.com>')
        ->and(WpState::$logs)->toBe([]);
});

it('logs a failed send by subject, without the recipient', function () {
    WpState::$mailResult = false;

    expect($this->mailer->sendCompletion('a@b.com', 'Group'))->toBeFalse()
        ->and(WpState::$logs)->toBe([['confur', 'error', 'Email was not sent', ['subject' => 'Done']]]);
});

describe('sending through sendmail', function () {
    beforeEach(function () {
        // Whether the swap is hooked at the moment wp_mail() runs.
        $this->hookedWhileSending = null;
        Functions\when('wp_mail')->alias(function (): bool {
            $this->hookedWhileSending = has_action('phpmailer_init', [Mailer::class, 'useSendmail']) !== false;

            return true;
        });

        $this->phpmailer = fn (string $transport): object => new class ($transport) {
            public function __construct(public string $Mailer)
            {
            }

            public function isSendmail(): void
            {
                $this->Mailer = 'sendmail';
            }
        };
    });

    it('is on by default, for that one email only', function () {
        Mailer::fromOptions()->send('a@b.com', 'from@b.com', 'Sub', 'Body');

        expect($this->hookedWhileSending)->toBeTrue()
            ->and(has_action('phpmailer_init', [Mailer::class, 'useSendmail']))->toBeFalse();
    });

    it('is on for settings saved before the option existed', function () {
        WpState::$options['confur_email_settings'] = ['support' => 'support@example.org'];

        Mailer::fromOptions()->send('a@b.com', 'from@b.com', 'Sub', 'Body');

        expect($this->hookedWhileSending)->toBeTrue();
    });

    it('can be switched off', function () {
        WpState::$options['confur_email_settings'] = ['send_via_sendmail' => false];

        expect(Mailer::fromOptions()->send('a@b.com', 'from@b.com', 'Sub', 'Body'))->toBeTrue()
            ->and($this->hookedWhileSending)->toBeFalse();
    });

    it('is unhooked again when the send throws', function () {
        Functions\when('wp_mail')->alias(static fn () => throw new \RuntimeException('no'));

        expect(fn () => $this->mailer->send('a@b.com', 'from@b.com', 'Sub', 'Body'))->toThrow(\RuntimeException::class)
            ->and(has_action('phpmailer_init', [Mailer::class, 'useSendmail']))->toBeFalse();
    });

    it('replaces mail() and nothing else', function (string $transport, string $expected) {
        $phpmailer = ($this->phpmailer)($transport);

        Mailer::useSendmail($phpmailer);

        expect($phpmailer->Mailer)->toBe($expected);
    })->with([
        'mail()' => ['mail', 'sendmail'],
        'SMTP'   => ['smtp', 'smtp'],
    ]);
});

describe('the registration confirmation', function () {
    it('refuses an invalid address', function () {
        expect($this->mailer->sendConfirmation('not-an-email', 'Group', 'http://x'))->toBeFalse()
            ->and(WpState::$mail)->toBe([]);
    });

    it('comes from the registration reply address', function () {
        $this->mailer->sendConfirmation('a@b.com', 'Group', 'http://x/a');

        expect(($this->lastMail)()['headers'])->toContain('From: Example Intergroup <reply@example.org>')
            ->and(($this->lastMail)()['subject'])->toBe('Confirmed');
    });

    it('names the Last Question for an All Committees allocation', function () {
        $this->mailer->sendConfirmation('a@b.com', 'Group', 'http://x/a', '7');

        expect(($this->lastMail)()['message'])->toContain('Last Question');
    });

    it('names the committee and flags a repeat registration', function () {
        $this->mailer->sendConfirmation('a@b.com', 'Group', 'http://x/a', '3', true);

        expect(($this->lastMail)()['message'])->toContain('Committee: 3', 'already registered');
    });
});

describe('the completion thanks', function () {
    it('refuses an invalid address', function () {
        expect($this->mailer->sendCompletion('bad', 'Group'))->toBeFalse();
    });

    it('thanks the group from the registration reply address', function () {
        expect($this->mailer->sendCompletion('a@b.com', 'Group'))->toBeTrue();

        $sent = ($this->lastMail)();
        expect($sent['message'])->toContain('Thanks Group')
            ->and($sent['headers'])->toContain('From: Example Intergroup <reply@example.org>');
    });

    it('falls back to the bundled template file', function () {
        // No admin-customised template → the packaged emails/AnswersComplete.html.
        WpState::$options = [];

        expect($this->mailer->sendCompletion('a@b.com', 'Group'))->toBeTrue()
            ->and(($this->lastMail)()['message'])->not->toBe('');
    });
});

describe('the blocked-registration notice', function () {
    it('refuses an invalid address', function () {
        expect($this->mailer->sendRegistrationBlocked('bad'))->toBeFalse();
    });

    it('comes from support', function () {
        expect($this->mailer->sendRegistrationBlocked('a@b.com'))->toBeTrue();

        $sent = ($this->lastMail)();
        expect(strtolower($sent['message']))->toContain('blocked')
            ->and($sent['headers'])->toContain('From: Example Intergroup <support@example.org>');
    });
});

it('sends a registration error as escaped text from support', function () {
    $escape = static fn (mixed $t): string => htmlspecialchars((string) $t, ENT_QUOTES, 'UTF-8');
    \Brain\Monkey\Functions\when('esc_html')->alias($escape);

    $this->mailer->sendRegistrationError('a@b.com', 'Error: X', 'Something <went> wrong');

    $sent = ($this->lastMail)();
    expect($sent['subject'])->toBe('Error: X')
        ->and($sent['message'])->toBe('<p>Something &lt;went&gt; wrong</p>')
        ->and($sent['headers'])->toContain('From: Example Intergroup <support@example.org>');
});

it('builds itself from the saved settings', function () {
    WpState::$options['confur_email_settings'] = [
        'registration_reply' => 'saved-reply@example.org',
        'support' => 'saved-support@example.org',
    ];

    Mailer::fromOptions()->sendRegistrationError('a@b.com', 'Error', 'Message');

    // Saved before the sender name existed, so it is the default one.
    expect(($this->lastMail)()['headers'])->toContain('From: Bristol and District Intergroup <saved-support@example.org>');
});

it('sends under the saved sender name', function (mixed $saved, string $expected) {
    WpState::$options['confur_email_settings'] = ['support' => 's@example.org', 'sender_name' => $saved];

    Mailer::fromOptions()->sendRegistrationError('a@b.com', 'Error', 'Message');

    expect(($this->lastMail)()['headers'])->toContain('From: ' . $expected . ' <s@example.org>');
})->with([
    'a name'                         => ['Devon Intergroup', 'Devon Intergroup'],
    // wp_mail() would call a nameless sender "WordPress".
    'blank'                          => ['  ', 'Bristol and District Intergroup'],
    'characters that end the name'   => ['"Devon" <Intergroup>', 'Devon Intergroup'],
]);
