<?php
/*
 *  Author: Aaron Sollman
 *  Email:  unclepong@gmail.com
 *  Date:   12/04/26
 *  Time:   23:00
*/


namespace Foamycastle\LittleLog;

use DateTimeImmutable;
use DateTimeZone;
use Psr\Log\InvalidArgumentException;
use Psr\Log\LogLevel;

interface LogEntryInterface
{
    /**
     * Return the timestamp of the log entry
     * @return DateTimeImmutable
     */
    public function getTimestamp(): DateTimeImmutable;

    /**
     * Set the timestamp of the log entry
     * @param DateTimeImmutable $timeStamp
     * @return void
     */
    public function setTimestamp(DateTimeImmutable $timeStamp):void;

    /**
     * Return the timezone of the log entry
     * @return DateTimeZone|null
     */
    public function getTimezone(): ?DateTimeZone;

    /**
     * Set the timezone of the log entry
     * @param DateTimeZone $timezone
     * @return void
     */
    public function setTimezone(DateTimeZone $timezone):void;

    /**
     * Return the log level
     * @return LogLevel::*
     * @phpstan-return LogLevel::*
     */
    public function getLevel():string;

    /**
     * Set the log level
     * @param string<LogLevel::*> $level The level indicator
     * @throws InvalidArgumentException
     * @return void
     */
    public function setLevel(string $level):void;

    /**
     * Return the log message
     * @return string The log message
     */
    public function getMessage():string;

    /**
     * Set the log message
     * @param string $message
     * @return void
     */
    public function setMessage(string $message):void;

    /**
     * Return the extra data associated with the log entry
     * @return array<string,mixed>
     */
    public function getContext():array;

    /**
     * Set the extra data associated with the log entry
     * @param array<string,mixed> $context
     * @return void
     */
    public function setContext(array $context):void;

}