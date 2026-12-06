<?php
/*
 *  Author: Aaron Sollman
 *  Email:  unclepong@gmail.com
 *  Date:   12/05/26
 *  Time:   21:41
*/


namespace Foamycastle\LittleLog;

use Foamycastle\LittleLog\LogFormat;

class LineFormat extends LogFormat
{


    /**
     * @inheritDoc
     */
    protected function formatMessage(): string
    {
        return sprintf(
            "%s %s %s",
            $this->getLogEntry()->getTimestamp()->format(DATE_ATOM),
            $this->getLogEntry()->getLevel(),
            $this->getLogEntry()->getMessage()
        );
    }
}