<?php

namespace Foamycastle\LittleLog\Tests\Fixtures;

use Foamycastle\LittleLog\LogEntryInterface;
use Foamycastle\LittleLog\LogFormat;
use Foamycastle\LittleLog\LogStorage;

/**
 * Records every entry that reaches writeEntry(), and can be told to throw.
 */
final class SpyStorage extends LogStorage
{
    /** @var list<LogEntryInterface> */
    public array $written = [];

    public ?\Throwable $throw = null;

    protected function writeEntry(LogEntryInterface $entry): void
    {
        if ($this->throw !== null) {
            throw $this->throw;
        }
        $this->written[] = $entry;
    }

    /** Expose the protected factory to tests. */
    public function exposeCreateFormatter(LogEntryInterface $entry): LogFormat
    {
        return $this->createFormatter($entry);
    }
}
