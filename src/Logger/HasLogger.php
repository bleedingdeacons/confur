<?php

declare(strict_types=1);

namespace Confur\Logger;

/**
 * Confur's logging: Scribe's HasLogger on one channel, `confur`, so every line
 * names the plugin in the log and Monitor's error alerts can be scoped to it,
 * and exceptionContext() for logging a caught exception.
 */
trait HasLogger
{
    use \Scribe\HasLogger;

    public const LOG_CHANNEL = 'confur';

    protected static function logChannel(): string
    {
        return self::LOG_CHANNEL;
    }

    /**
     * Log context for a caught exception: its message and class, and its
     * trace when asked for.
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
}
