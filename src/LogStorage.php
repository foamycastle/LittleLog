<?php
/*
 *  Author: Aaron Sollman
 *  Email:  unclepong@gmail.com
 *  Date:   12/05/26
 *  Time:   13:26
*/


namespace Foamycastle\LittleLog;

use InvalidArgumentException;
use Psr\Log\LogLevel;
use ReflectionClass;
use ReflectionException;
use Throwable;

abstract class LogStorage implements LogStorageInterface
{
    /**
     * The class name of the formatter
     * @var class-string<LogFormat>
     */
    protected string $formatterClass;

    /**
     * @var string<LogLevel::*> Minimum level required for a write to occur
     */
    protected string $minimumLevel;

    /**
     * Build the storage strategy. Indicate the minimum level required for a write to take place
     * @param class-string<LogFormat> $formatter
     * @param string<LogLevel::*> $minimumLevel
     * @throws ReflectionException
     */
    public function __construct(string $formatter, string $minimumLevel = LogLevel::DEBUG)
    {

        if(!is_subclass_of($formatter,LogFormat::class)) {
            throw new InvalidArgumentException('$formatter must be a class string of a subclass of LogFormat');
        }

        //must be concrete subclass
        if (!(new ReflectionClass($formatter)->isInstantiable())) {
            throw new InvalidArgumentException('$formatter must not be abstract');
        }

        if (LogEntry::validateLevel($minimumLevel)) {
            $this->minimumLevel = $minimumLevel;
        }else{
            throw new InvalidArgumentException('$minimumLevel must be a valid log level');
        }
        $this->formatterClass=$formatter;
    }

    /**
     * Create a formatter class that formats the log entry
     * @param LogEntryInterface $entry
     * @return LogFormat
     */
    protected function createFormatter(LogEntryInterface $entry): LogFormat
    {
        return new $this->formatterClass($entry);
    }

    /**
     * An implementation of shared rules
     * @param LogEntryInterface $entry
     * @return void
     */
    final public function write(LogEntryInterface $entry): void
    {
        /*
         * Filter message for minimum severity
         */
        $minimumSeverity = LogEntry::getSeverity($this->minimumLevel);
        $messageSeverity = LogEntry::getSeverity($entry->getLevel());

        if($messageSeverity === LogEntry::INVALID_SEVERITY || $minimumSeverity === LogEntry::INVALID_SEVERITY) {
            //cancel the write because the severity level is invalid
            return;
        }

        if($minimumSeverity < $messageSeverity) {
            //minimum message severity not met
            return;
        }

        try{
            $this->writeEntry($entry);
        }catch(Throwable $exception){
            //catch errors that may arise from writing the entry

        }
    }

    /**
     * Perform the actual write to storage
     * @param LogEntryInterface $entry
     * @return void
     */
    abstract protected function writeEntry(LogEntryInterface $entry): void;
}