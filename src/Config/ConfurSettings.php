<?php

namespace Confur\Config;

use Confur\Logger\HasLogger;

/**
 * Confur Settings Manager
 * Handles storage and retrieval of plugin settings using WordPress options
 */
class ConfurSettings
{
    use HasLogger;

    // Option name for storing email settings
    private const OPTION_NAME = 'confur_email_settings';

    // Option name for storing email blocklist
    private const BLOCKLIST_OPTION_NAME = 'confur_email_blocklist';

    /** The name Confur's emails come from until an administrator changes it. */
    public const DEFAULT_SENDER_NAME = 'Bristol and District Intergroup';

    // Default settings
    private const DEFAULTS = [
        'sender_name' => self::DEFAULT_SENDER_NAME,
        'registration_reply' => 'conference@aa-bristol.org',
        'support' => 'support@aa-bristol.org',
        'delete_blocked_posts' => false,
        'enable_duplicate_detection' => true,
        'send_via_sendmail' => true,
    ];

    /**
     * Get all email settings
     *
     * @return array<string, mixed> Email settings
     */
    public static function getAll(): array
    {
        $settings = get_option(self::OPTION_NAME, false);

        // If option doesn't exist, initialize with defaults
        if ($settings === false) {
            self::initialize();
            return self::DEFAULTS;
        }

        // If not an array, something went wrong - return defaults
        if (!is_array($settings)) {
            return self::DEFAULTS;
        }

        // Merge with defaults to ensure all keys exist
        return wp_parse_args($settings, self::DEFAULTS);
    }

    /**
     * Initialize email settings with defaults if they don't exist
     *
     * @return bool True if initialized, false if already exists
     */
    public static function initialize(): bool
    {
        // Only initialize if option doesn't exist
        if (get_option(self::OPTION_NAME) === false) {
            return add_option(self::OPTION_NAME, self::DEFAULTS);
        }

        return false;
    }

    /**
     * Get the name Confur's emails come from
     *
     * Never blank: without a name, wp_mail() calls the sender "WordPress".
     *
     * @return string Sender name
     */
    public static function getSenderName(): string
    {
        $settings = self::getAll();
        return self::sanitizeSenderName($settings['sender_name']);
    }

    /**
     * Clean a sender name for use in a From header, or the default if nothing is left
     *
     * Angle brackets and double quotes are removed because they delimit the
     * name and address in that header.
     */
    private static function sanitizeSenderName(mixed $name): string
    {
        $name = is_string($name) ? sanitize_text_field(str_replace(['<', '>', '"'], '', $name)) : '';

        return $name !== '' ? $name : self::DEFAULT_SENDER_NAME;
    }

    /**
     * Get registration reply email
     *
     * @return string Email address
     */
    public static function getRegistrationReplyEmail(): string
    {
        $settings = self::getAll();
        return $settings['registration_reply'];
    }

    /**
     * Get support email
     *
     * @return string Email address
     */
    public static function getSupportEmail(): string
    {
        $settings = self::getAll();
        return $settings['support'];
    }

    /**
     * Check if blocked posts should be deleted
     *
     * @return bool True if blocked posts should be deleted, false otherwise
     */
    public static function shouldDeleteBlockedPosts(): bool
    {
        $settings = self::getAll();
        return !empty($settings['delete_blocked_posts']);
    }

    /**
     * Check if duplicate registration detection is enabled
     *
     * On unless it has been switched off, including on a site whose settings
     * were saved before the option existed.
     *
     * @return bool True if duplicate detection is enabled, false otherwise
     */
    public static function isDuplicateDetectionEnabled(): bool
    {
        $settings = self::getAll();
        return !empty($settings['enable_duplicate_detection']);
    }

    /**
     * Check if Confur's emails should go through sendmail, not PHP's mail()
     *
     * On unless it has been switched off, including on a site whose settings
     * were saved before the option existed.
     *
     * @return bool True if sendmail should be used, false otherwise
     */
    public static function shouldSendViaSendmail(): bool
    {
        $settings = self::getAll();
        return !empty($settings['send_via_sendmail']);
    }

    /**
     * Update all email settings
     *
     * @param array<string, mixed> $settings Email settings to update
     * @return bool True on success, false on failure
     */
    public static function updateAll(array $settings): bool
    {
        // Sanitize email addresses - use trim and sanitize_email
        $sanitized = [
            'sender_name' => self::sanitizeSenderName($settings['sender_name'] ?? ''),
            'registration_reply' => sanitize_email(trim($settings['registration_reply'] ?? '')),
            'support' => sanitize_email(trim($settings['support'] ?? '')),
            'delete_blocked_posts' => !empty($settings['delete_blocked_posts']),
            // On by default, so a caller that does not mention them leaves them on.
            'enable_duplicate_detection' => (bool) ($settings['enable_duplicate_detection'] ?? self::DEFAULTS['enable_duplicate_detection']),
            'send_via_sendmail' => (bool) ($settings['send_via_sendmail'] ?? self::DEFAULTS['send_via_sendmail']),
        ];

        // Validate only email fields.
        //
        // Which field failed is logged; the address itself is not. The log
        // is not the audit trail — Scrutiny is — so addresses are named by
        // setting key only.
        $emailFields = ['registration_reply', 'support'];
        foreach ($emailFields as $key) {
            $email = $sanitized[$key];

            if (empty($email)) {
                self::logNotice('Email settings not saved: a setting is empty', ['setting' => $key]);
                return false;
            }

            if (!is_email($email)) {
                self::logNotice('Email settings not saved: a setting is not a valid address', ['setting' => $key]);
                return false;
            }
        }

        // Get current values to check if anything changed
        $current = get_option(self::OPTION_NAME, []);

        // update_option returns false if the value is unchanged
        // So we need to check if update happened OR if values are already correct
        $result = update_option(self::OPTION_NAME, $sanitized);

        // If update_option returned false, check if it's because values are already the same
        if (!$result) {
            // Compare current with new values
            if ($current === $sanitized) {
                self::logDebug('Email settings unchanged');
                return true; // Values are already correct, return success
            }
        }

        self::logDebug('Email settings saved', ['updated' => $result]);

        return $result;
    }

    /**
     * Reset to default values
     *
     * @return bool True on success, false on failure
     */
    public static function resetToDefaults(): bool
    {
        return update_option(self::OPTION_NAME, self::DEFAULTS);
    }

    /**
     * Get default values
     *
     * @return array<string, mixed> Default email settings
     */
    public static function getDefaults(): array
    {
        return self::DEFAULTS;
    }

    /**
     * Get the email blocklist
     *
     * @return array<int, string> Array of blocked email addresses
     */
    public static function getBlocklist(): array
    {
        $blocklist = get_option(self::BLOCKLIST_OPTION_NAME, []);

        if (!is_array($blocklist)) {
            return [];
        }

        return $blocklist;
    }

    /**
     * Update the email blocklist
     *
     * @param array<int, string> $emails Array of email addresses to block
     * @return bool True on success, false on failure
     */
    public static function updateBlocklist(array $emails): bool
    {
        // Sanitize and validate each email
        $sanitized = [];
        foreach ($emails as $email) {
            $email = sanitize_email(trim($email));
            if (!empty($email) && is_email($email)) {
                $sanitized[] = strtolower($email);
            }
        }

        // Remove duplicates
        $sanitized = array_unique($sanitized);

        // Sort alphabetically for easier viewing
        sort($sanitized);

        return update_option(self::BLOCKLIST_OPTION_NAME, $sanitized);
    }

    /**
     * Add an email to the blocklist
     *
     * @param string $email Email address to add
     * @return bool True on success, false on failure
     */
    public static function addToBlocklist(string $email): bool
    {
        $email = sanitize_email(trim($email));

        if (empty($email) || !is_email($email)) {
            return false;
        }

        $blocklist = self::getBlocklist();
        $email = strtolower($email);

        if (!in_array($email, $blocklist)) {
            $blocklist[] = $email;
            return self::updateBlocklist($blocklist);
        }

        return true; // Already exists
    }

    /**
     * Remove an email from the blocklist
     *
     * @param string $email Email address to remove
     * @return bool True on success, false on failure
     */
    public static function removeFromBlocklist(string $email): bool
    {
        $email = strtolower(sanitize_email(trim($email)));
        $blocklist = self::getBlocklist();

        $key = array_search($email, $blocklist);
        if ($key !== false) {
            unset($blocklist[$key]);
            return self::updateBlocklist(array_values($blocklist));
        }

        return true; // Already not in list
    }

    /**
     * Check if an email is blocked
     *
     * @param string $email Email address to check
     * @return bool True if blocked, false otherwise
     */
    public static function isBlocked(string $email): bool
    {
        $email = strtolower(sanitize_email(trim($email)));
        $blocklist = self::getBlocklist();

        return in_array($email, $blocklist);
    }

    /**
     * Clear the entire blocklist
     *
     * @return bool True on success, false on failure
     */
    public static function clearBlocklist(): bool
    {
        return update_option(self::BLOCKLIST_OPTION_NAME, []);
    }
}
