<?php

declare(strict_types=1);

namespace Confur\Logger;

/**
 * Unity's logger, on one channel, `confur`, so every line names the plugin on
 * Sentinel's log screen and Monitor's error alerts can be scoped to it.
 *
 * It adds two things to Unity's:
 *
 * - **It falls back to error_log() when Sentinel is absent**, rather than
 *   dropping the message. Confur does not require Sentinel, and before this
 *   trait every one of these messages went to the PHP error log; a site
 *   without Sentinel keeps them there.
 * - exceptionContext(), for a caught exception.
 *
 * Messages and context are written to Sentinel's table and shown on its
 * admin screen, and anything at `error` or above can be pushed to Monitor.
 * Keep members' answers and email addresses out of both, as before: name
 * posts by ID and settings by key.
 */
trait HasLogger
{
    use \Unity\Logger\HasLogger;

    protected static function logChannel(): string
    {
        return 'confur';
    }

    /**
     * The usual context for a caught exception: its message and class, plus
     * the stack trace when asked for.
     *
     * @return array<string, string>
     */
    public static function exceptionContext(\Throwable $e, bool $withTrace = false): array
    {
        $context = ['error' => $e->getMessage(), 'exception' => $e::class];

        if ($withTrace) {
            $context['trace'] = $e->getTraceAsString();
        }

        return $context;
    }

    /** @param array<string, mixed> $context */
    protected static function logWithoutSentinel(string $level, string $message, array $context): void
    {
        $line = sprintf('[%s] %s: %s', self::logChannel(), strtoupper($level), $message);

        if ($context !== []) {
            $line .= ' ' . (json_encode($context, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR) ?: '');
        }

        error_log($line);
    }
}
