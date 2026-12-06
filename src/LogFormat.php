<?php
/*
 *  Author: Aaron Sollman
 *  Email:  unclepong@gmail.com
 *  Date:   12/05/26
 *  Time:   12:40
*/


namespace Foamycastle\LittleLog;

/**
 * Base class for the purposes of extension into subclass formatters
 */
abstract class LogFormat implements \Stringable
{
    protected LogEntryInterface $logEntry;

    /**
     * Default constructor. Any overridden constructor must set the `$logEntry` property or call `parent::__construct`
     * @param LogEntryInterface $logEntry
     */
    public function __construct(LogEntryInterface $logEntry)
    {
        $this->logEntry = $logEntry;
    }

    /**
     * Return the `$logEntry` property
     * @return LogEntryInterface
     */
    public function getLogEntry(): LogEntryInterface
    {
        return $this->logEntry;
    }

    /**
     * Set the `$logEntry` property
     * @param LogEntryInterface $logEntry
     * @return void
     */
    public function setLogEntry(LogEntryInterface $logEntry):void
    {
        $this->logEntry = $logEntry;
    }

    /**
     * format the message
     * @return string
     */
    abstract protected function formatMessage(): string;

    public function __toString(): string
    {
        return $this->formatMessage();
    }
}