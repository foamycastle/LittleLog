<?php

namespace Foamycastle\LittleLog\Tests\Fixtures;

use Foamycastle\LittleLog\LogFormat;

/** Not instantiable from outside, so storage must reject it. */
final class PrivateCtorFormat extends LogFormat
{
    private function __construct()
    {
    }

    protected function formatMessage(): string
    {
        return '';
    }
}
