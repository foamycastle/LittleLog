<?php
/*
 *  Author: Aaron Sollman
 *  Email:  unclepong@gmail.com
 *  Date:   12/04/26
 *  Time:   22:48
*/


namespace Foamycastle\LittleLog;

use DateTimeImmutable;
use DateTimeZone;
use Psr\Log\InvalidArgumentException;
use Psr\Log\LogLevel;

abstract class LogEntry implements LogEntryInterface
{

    /**
     * The position of each level in the array translates to its severity ranking
     * @var array
     */
    public const array SEVERITY_RANK = [
        LogLevel::EMERGENCY,
        LogLevel::ALERT,
        LogLevel::CRITICAL,
        LogLevel::ERROR,
        LogLevel::WARNING,
        LogLevel::NOTICE,
        LogLevel::INFO,
        LogLevel::DEBUG,
    ];

    public const int INVALID_SEVERITY = 8;

    private string $level = LogLevel::DEBUG;
    private string $message = "";
    private array $context = [];
    private DateTimeImmutable $timestamp;

    public function __construct()
    {
        //retrieve the timezone from php.ini if it is set
        if(ini_get('date.timezone')) {
            $this->setTimestamp(
                new DateTimeImmutable(
                    'now',
                    new DateTimeZone(ini_get('date.timezone'))
                )
            );
        }else{
            $this->setTimestamp(
                new DateTimeImmutable(
                    'now',
                    new DateTimeZone('UTC')
                )
            );
        }
    }

    /**
     * @inheritDoc
     */
    public function getTimestamp(): DateTimeImmutable
    {
        return $this->timestamp ??= new DateTimeImmutable('now');
    }

    /**
     * @inheritDoc
     */
    public function setTimestamp(DateTimeImmutable $timeStamp): void
    {
        $this->timestamp  = $timeStamp;
    }

    /**
     * @inheritDoc
     */
    public function getTimezone(): ?DateTimeZone
    {
        return isset($this->timestamp) ? $this->timestamp->getTimezone() : null;
    }

    /**
     * @inheritDoc
     */
    public function setTimezone(DateTimeZone $timezone): void
    {
        if(isset($this->timestamp)) {
            $this->timestamp = $this->timestamp->setTimezone($timezone);
        }
    }


    /**
     * @inheritDoc
     */
    final public function getLevel():string
    {
        return $this->level;
    }

    /**
     * @inheritDoc
     */
    public function setLevel(string $level):void
    {

        if(!self::validateLevel($level)) {
            throw new InvalidArgumentException("Invalid log level: $level");
        }
        $this->level = strtolower($level);
    }

    /**
     * @inheritDoc
     */
    public function getMessage():string
    {
        return $this->message;
    }

    /**
     * @inheritDoc
     */
    public function setMessage(string $message):void
    {
        $this->message = $this->cleanseMessage($message);
    }

    /**
     * @inheritDoc
     */
    public function getContext():array
    {
        return $this->context;
    }

    /**
     * @inheritDoc
     */
    public function setContext(array $context):void
    {
        $this->context = $context;
    }

    /**
     * Indicate the entry's severity with an integer
     * @param string $level
     * @return int
     */
    public static function getSeverity(string $level):int
    {
        $level = strtolower($level);

        /**
         * @var int|false $find locate the level inside the severity array
         */
        $find = array_search($level, self::SEVERITY_RANK, true);

        //severity not found in the array
        if($find === false) {
            return self::INVALID_SEVERITY;
        }

        return $find;
    }
    public static function validateLevel(string $level):bool
    {
        $level = strtolower($level);
        $find = array_search($level, self::SEVERITY_RANK, true);
        return $find !== false;
    }

    /**
     * Message helper that trims and escapes line feeds
     * @param string $message
     * @return string
     */
    private function cleanseMessage(string $message):string
    {
        //trim outer white space
        $message = trim($message);

        //identify lines breaks
        $lines = preg_split("/\r\n|\n|\r/", $message) ?: [];

        if($lines === false) {
            $lines = [];
        }

        $message = implode(" -- ", $lines);

        return $message;
    }
}