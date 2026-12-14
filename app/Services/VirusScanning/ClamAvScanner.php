<?php

namespace App\Services\VirusScanning;

use Closure;

/**
 * Streams files to a running clamd over its socket with the INSTREAM
 * command, so the PHP process needs no extension and clamd never has to read
 * the application's private storage. Any answer other than a clear
 * "OK" or "FOUND" is treated as "could not scan".
 *
 * @see https://docs.clamav.net/manual/Usage/Scanning.html#clamd
 */
class ClamAvScanner implements VirusScanner
{
    private const CHUNK_BYTES = 8192;

    /**
     * @param  string  $socket  e.g. tcp://127.0.0.1:3310 or unix:///run/clamd.scan/clamd.sock
     * @param  (Closure(): resource)|null  $connect  replaces the socket connection in tests
     */
    public function __construct(
        private readonly string $socket,
        private readonly float $timeoutSeconds = 60.0,
        private readonly ?Closure $connect = null,
    ) {}

    public function socket(): string
    {
        return $this->socket;
    }

    public function ping(): bool
    {
        try {
            $stream = $this->open();
        } catch (VirusScannerUnavailable) {
            return false;
        }

        try {
            return $this->send($stream, "zPING\0") && $this->readReply($stream) === 'PONG';
        } catch (VirusScannerUnavailable) {
            return false;
        } finally {
            fclose($stream);
        }
    }

    public function scan(string $path): ScanResult
    {
        $file = is_file($path) && is_readable($path) ? fopen($path, 'rb') : false;

        if ($file === false) {
            throw new VirusScannerUnavailable('The uploaded file could not be read for scanning.');
        }

        try {
            $stream = $this->open();

            try {
                $this->stream($file, $stream);
                $reply = $this->readReply($stream);
            } finally {
                fclose($stream);
            }
        } finally {
            fclose($file);
        }

        return $this->parse($reply);
    }

    /**
     * @param  resource  $file
     * @param  resource  $stream
     */
    private function stream($file, $stream): void
    {
        if (! $this->send($stream, "zINSTREAM\0")) {
            return;
        }

        while (! feof($file)) {
            $chunk = fread($file, self::CHUNK_BYTES);

            if ($chunk === false) {
                throw new VirusScannerUnavailable('The uploaded file could not be read for scanning.');
            }

            // clamd closes the connection early (e.g. StreamMaxLength exceeded);
            // its reply explains why, so stop sending and read it.
            if ($chunk !== '' && ! $this->send($stream, pack('N', strlen($chunk)).$chunk)) {
                return;
            }
        }

        $this->send($stream, pack('N', 0));
    }

    private function parse(string $reply): ScanResult
    {
        if ($reply === 'stream: OK') {
            return ScanResult::clean();
        }

        if (preg_match('/\Astream: (.+) FOUND\z/', $reply, $match) === 1) {
            return ScanResult::infected($match[1]);
        }

        throw new VirusScannerUnavailable('ClamAV could not scan the file: '.($reply === '' ? 'no reply' : $reply));
    }

    /**
     * @return resource
     */
    private function open()
    {
        if ($this->connect) {
            $stream = ($this->connect)();
        } else {
            $errorMessage = '';
            $stream = $this->withoutPhpWarnings(function () use (&$errorMessage) {
                return stream_socket_client($this->socket, $errorCode, $errorMessage, $this->timeoutSeconds);
            });

            if ($stream === false) {
                throw new VirusScannerUnavailable("Unable to connect to ClamAV at {$this->socket}: {$errorMessage}");
            }
        }

        $seconds = (int) $this->timeoutSeconds;
        stream_set_timeout($stream, $seconds, (int) (($this->timeoutSeconds - $seconds) * 1_000_000));

        return $stream;
    }

    /**
     * @param  resource  $stream
     */
    private function send($stream, string $bytes): bool
    {
        while ($bytes !== '') {
            $written = $this->withoutPhpWarnings(fn () => fwrite($stream, $bytes));

            if ($written === false || $written === 0) {
                return false;
            }

            $bytes = substr($bytes, $written);
        }

        return true;
    }

    /**
     * Socket failures are reported through return values and turned into
     * VirusScannerUnavailable, so the PHP warning that accompanies them is noise.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    private function withoutPhpWarnings(Closure $callback): mixed
    {
        set_error_handler(fn (): bool => true);

        try {
            return $callback();
        } finally {
            restore_error_handler();
        }
    }

    /**
     * Replies to z-prefixed commands end with a NUL byte.
     *
     * @param  resource  $stream
     */
    private function readReply($stream): string
    {
        $reply = '';

        while (! str_contains($reply, "\0")) {
            $bytes = fread($stream, 1024);

            if (stream_get_meta_data($stream)['timed_out']) {
                throw new VirusScannerUnavailable("ClamAV at {$this->socket} did not answer in time.");
            }

            if ($bytes === false || $bytes === '') {
                if (feof($stream)) {
                    break;
                }

                continue;
            }

            $reply .= $bytes;
        }

        return trim(strstr($reply, "\0", true) ?: $reply);
    }
}
