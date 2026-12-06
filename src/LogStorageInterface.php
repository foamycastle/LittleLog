<?php
/*
 *  Author: Aaron Sollman
 *  Email:  unclepong@gmail.com
 *  Date:   12/05/26
 *  Time:   12:46
*/


namespace Foamycastle\LittleLog;

interface LogStorageInterface
{
    public function write(LogEntryInterface $entry):void;
}