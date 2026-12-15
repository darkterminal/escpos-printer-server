<?php
declare(strict_types=1);

namespace Darkterminal\EscposPrinterServer\Utils;

trait LoggerTrait
{
    /**
     * Log directory path
     * @var string
     */
    protected string $logDirectory = '';

    private function resolveLogDirectory(): string
    {
        if ($this->logDirectory !== '') {
            return $this->logDirectory;
        }

        $phar = class_exists('Phar') ? \Phar::running(false) : '';
        $baseDir = $phar !== '' ? dirname($phar) : dirname(__DIR__, 2);

        return $baseDir . DIRECTORY_SEPARATOR . 'logs';
    }

    /**
     * Log a message with specified type
     */
    private function log(string $message, string $type = 'INFO'): void
    {
        $timestamp = date('Y-m-d H:i:s');
        $logEntry = "[$timestamp] [$type] $message" . PHP_EOL;

        $logDirectory = $this->resolveLogDirectory();
        $this->logDirectory = $logDirectory;

        if (!is_dir($logDirectory)) {
            mkdir($logDirectory, 0777, true);
        }

        $filename = $logDirectory . DIRECTORY_SEPARATOR . 'app_' . date('Y-m-d') . '.log';
        file_put_contents($filename, $logEntry, FILE_APPEND | LOCK_EX);

        echo $logEntry;
    }

    public function error(string $message): void
    {
        $this->log($message, 'ERROR');
    }

    public function info(string $message): void
    {
        $this->log($message, 'INFO');
    }

    public function warning(string $message): void
    {
        $this->log($message, 'WARNING');
    }

    public function debug(string $message): void
    {
        $this->log($message, 'DEBUG');
    }

    /**
     * Set custom log directory
     */
    public function setLogDirectory(string $directory): void
    {
        $this->logDirectory = rtrim($directory, DIRECTORY_SEPARATOR);
    }

    public function getLogDirectory(): string
    {
        $this->logDirectory = $this->resolveLogDirectory();

        if (!is_dir($this->logDirectory)) {
            mkdir($this->logDirectory, 0777, true);
        }

        return $this->logDirectory;
    }
}
