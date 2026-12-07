<?php

namespace Foamycastle\LittleLog\Tests\Fixtures;

use Foamycastle\LittleLog\LogEntry;
use Psr\Log\LogLevel;

/**
 * Minimal concrete LogEntry for tests.
 */
final class TestEntry extends LogEntry
{
    public function __construct(string $level = LogLevel::DEBUG, string $message = '', array $context = [])
    {
        parent::__construct();
        $this->setLevel($level);
        $this->setMessage($message);
        $this->setContext($context);
    }
}
