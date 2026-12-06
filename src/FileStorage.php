<?php
/*
 *  Author: Aaron Sollman
 *  Email:  unclepong@gmail.com
 *  Date:   12/05/26
 *  Time:   23:13
*/


namespace Foamycastle\LittleLog;

use Foamycastle\LittleLog\LogStorage;
use Psr\Log\LogLevel;

class FileStorage extends LogStorage
{

    /**
     * @var string the path to the file
     */
    private string $path;

    /**
     * @var resource the php internal file resource handle
     */
    private $handle;

    public function __construct(
        string $filePath,
        string $formatter,
        string $minimumLevel = LogLevel::DEBUG)
    {
        //build the parent
        parent::__construct($formatter, $minimumLevel);

        //check if path is a directory
        if(is_dir($filePath)){
            throw new FileStorageException("Path is a directory");
        }

        if(!(file_exists($filePath))){

            //path does not exist. first test if the parent path exists
            $parentDir = dirname($filePath);
            $filename = basename($filePath);
            if(!is_dir($parentDir)){
                //parent path does not exist
                //attempt to create it
                if(!@mkdir($parentDir,0775,true) && !is_dir($parentDir)){
                    throw new FileStorageException("Unable to create log directory: $parentDir",0x01);
                }
            }

            $filePath = $parentDir.DIRECTORY_SEPARATOR.$filename;

            //attempt to create file
            $handle = @fopen($filePath, "a");
            if($handle === false){
                throw new FileStorageException("Unable to open log file: ".$filePath,0x02);
            }
        }else {
            //check if the path is writable
            if (!is_writable($filePath)) {
                throw new FileStorageException("Unable to write log file: " . $filePath, 0x03);
            }

            //open existing path for append writes
            $handle = @fopen($filePath, "a");
            if ($handle === false) {
                throw new FileStorageException("Unable to open log file: " . $filePath, 0x04);
            }

        }
        $this->handle = $handle;
        $this->path = realpath($filePath);
    }
    public function __destruct()
    {
        fclose($this->handle);
    }

    /**
     * @inheritDoc
     */
    protected function writeEntry(LogEntryInterface $entry): void
    {
        $formattedString = (string)$this->createFormatter($entry);

        try {
            //obtain a file lock for writing
            if (flock($this->handle, LOCK_EX)) {

                //attempt a write operation
                if (($bytesWritten = fwrite($this->handle, $formattedString . "\n")) === false) {
                    throw new LogWriteException("Unable to write log entry: fwrite() failed");
                }

                //check if the number of bytes written matches the attempted write
                if ($bytesWritten < strlen($formattedString . "\n")) {
                    throw new LogWriteException("Partial write detected");
                }

                //unlock the file
            } else {
                //obtaining a file lock failed
                throw new LogWriteException("Unable to obtain file lock to write log entry: flock() failed");
            }
        }catch (LogWriteException $e){
            throw new LogWriteException("Unable to obtain file lock to write log entry: fwrite() failed", 0x05, $e);
        }
        finally{
            flock($this->handle, LOCK_UN);
        }

    }

    public function getPath(): string
    {
        return $this->path;
    }

    /**
     * @return resource
     */
    public function getHandle()
    {
        return $this->handle;
    }



}