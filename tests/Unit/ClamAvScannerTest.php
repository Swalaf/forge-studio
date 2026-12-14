<?php

namespace Tests\Unit;

use App\Services\VirusScanning\ClamAvScanner;
use App\Services\VirusScanning\VirusScannerUnavailable;
use PHPUnit\Framework\TestCase;

class ClamAvScannerTest extends TestCase
{
    /** @var list<resource> */
    private array $daemonEnds = [];

    /** @var list<string> */
    private array $files = [];

    protected function tearDown(): void
    {
        foreach ($this->daemonEnds as $end) {
            if (is_resource($end)) {
                fclose($end);
            }
        }

        foreach ($this->files as $file) {
            @unlink($file);
        }

        parent::tearDown();
    }

    public function test_clean_file_is_streamed_in_instream_chunks(): void
    {
        $contents = str_repeat('A', 20000);
        [$scanner, $daemon] = $this->scannerReplying("stream: OK\0");

        $result = $scanner->scan($this->file($contents));

        $this->assertFalse($result->infected);
        $this->assertNull($result->signature);
        $this->assertSame(
            "zINSTREAM\0"
                .pack('N', 8192).str_repeat('A', 8192)
                .pack('N', 8192).str_repeat('A', 8192)
                .pack('N', 3616).str_repeat('A', 3616)
                .pack('N', 0),
            stream_get_contents($daemon)
        );
    }

    public function test_infected_file_reports_the_signature(): void
    {
        [$scanner] = $this->scannerReplying("stream: Eicar-Test-Signature FOUND\0");

        $result = $scanner->scan($this->file('X5O!P%@AP'));

        $this->assertTrue($result->infected);
        $this->assertSame('Eicar-Test-Signature', $result->signature);
    }

    public function test_clamd_error_is_treated_as_unscanned(): void
    {
        [$scanner] = $this->scannerReplying("INSTREAM size limit exceeded. ERROR\0");

        $this->expectException(VirusScannerUnavailable::class);
        $this->expectExceptionMessage('INSTREAM size limit exceeded');

        $scanner->scan($this->file('big'));
    }

    public function test_connection_closed_without_a_verdict_is_treated_as_unscanned(): void
    {
        [$scanner, $daemon] = $this->scannerReplying('');
        fclose($daemon);

        $this->expectException(VirusScannerUnavailable::class);

        $scanner->scan($this->file('payload'));
    }

    public function test_unreachable_daemon_is_treated_as_unscanned(): void
    {
        $scanner = new ClamAvScanner('unix://'.sys_get_temp_dir().'/missing-clamd-'.uniqid().'.sock', 1.0);

        $this->expectException(VirusScannerUnavailable::class);
        $this->expectExceptionMessage('Unable to connect to ClamAV');

        $scanner->scan($this->file('payload'));
    }

    public function test_ping_expects_pong(): void
    {
        [$scanner, $daemon] = $this->scannerReplying("PONG\0");
        $this->assertTrue($scanner->ping());
        $this->assertSame("zPING\0", stream_get_contents($daemon));

        [$silent, $closed] = $this->scannerReplying('');
        fclose($closed);
        $this->assertFalse($silent->ping());

        $this->assertFalse((new ClamAvScanner('unix://'.sys_get_temp_dir().'/missing-clamd-'.uniqid().'.sock', 1.0))->ping());
    }

    /**
     * A connected socket pair stands in for clamd: the reply is queued before
     * the scanner connects, and what the scanner sent can be read afterwards.
     *
     * @return array{ClamAvScanner, resource}
     */
    private function scannerReplying(string $reply): array
    {
        [$clientEnd, $daemonEnd] = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
        $this->daemonEnds[] = $daemonEnd;

        if ($reply !== '') {
            fwrite($daemonEnd, $reply);
        }

        return [new ClamAvScanner('unix:///fake/clamd.sock', 2.0, fn () => $clientEnd), $daemonEnd];
    }

    private function file(string $contents): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'scan');
        file_put_contents($path, $contents);
        $this->files[] = $path;

        return $path;
    }
}
