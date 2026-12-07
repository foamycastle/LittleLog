<?php

namespace Foamycastle\LittleLog\Tests\Fixtures;

use Foamycastle\LittleLog\LogFormat;
use RuntimeException;

/** Always fails while formatting. */
final class ThrowingFormat extends LogFormat
{
    protected function formatMessage(): string
    {
        throw new RuntimeException('formatter failed');
    }
}
