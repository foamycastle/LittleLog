<?php
/*
 *  Author: Aaron Sollman
 *  Email:  unclepong@gmail.com
 *  Date:   12/05/26
 *  Time:   21:34
*/


namespace Foamycastle\LittleLog;

use Foamycastle\LittleLog\LogStorage;
use Psr\Log\LogLevel;
use ReflectionException;

class StreamStorage extends LogStorage implements \Stringable
{
    public const STR_MEM = 'memory';
    public const STR_STDOUT = 'stdout';
    public const STR_STDERR = 'stderr';


    /**
     * The php resource handle for the stream storage
     * @var resource $handle
     */
    protected $handle;

    /**
     * @param string $formatter
     * @param string<LogLevel::*> $minimumLevel
     * @param string<self::STR_*> $output
     * @throws ReflectionException
     * @throws StreamStorageException when opening a stream fails or when an invalid stream storage method is specified
     */
    public function __construct(
        string $formatter,
        string $minimumLevel = LogLevel::DEBUG,
        string $output = self::STR_MEM
    )
    {
        //build parent
        parent::__construct($formatter,$minimumLevel);

        //validate stream method
        if (!in_array($output, [self::STR_STDOUT, self::STR_STDERR, self::STR_MEM])) {
            throw new StreamStorageException("Invalid stream output method specified: $output",0x01);
        }

        //open stream for writing or throw when the stream is not allowed
        if(($handle=fopen('php://'.$output, 'w')) === false) {
            throw new StreamStorageException("Unable to open stream for writing",0x02);
        }

        $this->handle = $handle;
    }
    public function __destruct()
    {
        fclose($this->handle);
    }
    public function __toString(): string
    {
        return stream_get_contents($this->handle, -1, 0);
    }
    public function getLines():array
    {
        $lines=preg_split("/\r\n|\n|\r/", trim($this->__toString()));
        if (count($lines)==1 && $lines[0]=="") return [];
        return $lines;
    }

    final public function getHandle()
    {
        return $this->handle;
    }


    /**
     * @inheritDoc
     */
    protected function writeEntry(LogEntryInterface $entry): void
    {
        //Create the formatted log entry string
        $stringFormat = (string)$this->createFormatter($entry)."\n";

        //seek to the end of the stream
        fseek($this->handle, 0, SEEK_END);

        //attempt to put the entry in the memory stream or throw
        if(fwrite($this->handle, $stringFormat)===false){
            throw new LogWriteException("Unable to write log entry: fwrite() failed");
        }


    }
}