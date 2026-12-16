<?php

declare(strict_types=1);

namespace Tests\Unit\Logger;

use BleedingDeacons\WpMocks\WpState;
use Confur\Logger\HasLogger;

covers(HasLogger::class);

beforeEach(function () {
    $this->logger = new class {
        use HasLogger;
    };
});

describe('logging', function () {
    it('logs every class on the one confur channel', function () {
        $this->logger::logError('Something failed', ['post_id' => 3]);

        expect(WpState::$logs)->toBe([['confur', 'error', 'Something failed', ['post_id' => 3]]]);
    });

    it('forwards each level as itself', function (string $method, string $level) {
        $this->logger::$method('Message');

        expect(WpState::$logs[0][1])->toBe($level);
    })->with([
        ['logEmergency', 'emergency'],
        ['logAlert', 'alert'],
        ['logCritical', 'critical'],
        ['logError', 'error'],
        ['logWarning', 'warning'],
        ['logNotice', 'notice'],
        ['logInfo', 'info'],
        ['logDebug', 'debug'],
    ]);
});

describe('exceptionContext', function () {
    it('names the message and class, and the trace only when asked', function () {
        $e = new \RuntimeException('Broke');

        expect($this->logger::exceptionContext($e))->toBe(['error' => 'Broke', 'exception' => \RuntimeException::class])
            ->and($this->logger::exceptionContext($e, true))->toHaveKey('trace');
    });
});
