<?php
/*
 *  Author: Aaron Sollman
 *  Email:  unclepong@gmail.com
 *  Date:   12/07/26
 *  Time:   9:45
*/


namespace Foamycastle\LittleLog;

use Psr\Log\AbstractLogger;
use Psr\Log\InvalidArgumentException;
use Throwable;

class LittleLog extends AbstractLogger
{
    private const KEY_PATTERN = "/^[A-Za-z0-9_.]+$/";

    /**
     * Storage Object
     * @var LogStorageInterface
     */
    private LogStorageInterface $storage;

    public function __construct(LogStorageInterface $storage)
    {
        $this->storage = $storage;
    }

    /**
     * @inheritDoc
     */
    public function log($level, \Stringable|string $message, array $context = []): void
    {
        if(!is_string($level)) {
            throw new InvalidArgumentException("Log level must be a string.");
        }
        if(!LogEntry::validateLevel($level)){
            throw new InvalidArgumentException("Invalid log level: $level");
        }

        //set up entry
        $entry = new GenericLogEntry();
        $entry->setLevel($level);
        $entry->setContext($context);

        //extract scalar if necessary
        if($message instanceof \Stringable){
            $message = $message->__toString();
        }

        //interpolate context messages and apply message
        $this->interpolate($message, $context);
        $entry->setMessage($message);

        try {
            $this->storage->write($entry);
        }catch(Throwable $e){

        }

    }

    /**
     * Cycle through the context entries and extract special circumstances
     * @param string $message The message to cleanse
     * @param array $context context data that will be inserted into the message
     * @return void
     */
    private function interpolate(string &$message, array $context = []):void
    {
        /**
         * Builds interpolation map used for replacing context vars with
         * @var array<string,scalar>
         */
        $interpolationMap = [];

        foreach ($context as $key => $value) {

            //if the key string does not match specified pattern
            if (!preg_match(self::KEY_PATTERN,$key)==1) continue;

            //extract exceptions
            if (strtolower($key) === 'exception') {

                if($value instanceof Throwable) {
                    $this->handleContextEx($value);
                }
                continue;
            }

            $key = "{".$key."}";

            if(is_scalar($value)){
                $interpolationMap[$key] = $value;
            }
            elseif(is_null($value)){
                $interpolationMap[$key] = "null";
            }
            elseif($value instanceof \Stringable){
                $interpolationMap[$key] = (string)$value;
            }

        }
        $message = strtr($message, $interpolationMap);
    }

    /**
     * Handle an exception specified in the context of a log message
     * @param Throwable $throwable
     * @return void
     */
    private function handleContextEx(Throwable $throwable):void
    {
        //Handle Exceptions
    }

}