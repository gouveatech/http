<?php

declare(strict_types=1);

namespace GouveaTech\Http\Tests\Integration;

use RuntimeException;

/** Starts a private PHP development server for tests and owns its temporary log/process. */
final class SapiTestServer
{
    /** @var resource|null */
    private $process = null;

    private readonly string $temporaryDirectory;
    private readonly string $logPath;
    private string $baseUrl = '';

    public function __construct()
    {
        $this->temporaryDirectory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gt-http-sapi-' . bin2hex(random_bytes(8));
        if (!mkdir($this->temporaryDirectory)) {
            throw new RuntimeException('Could not create the temporary SAPI test directory.');
        }
        $this->logPath = $this->temporaryDirectory . DIRECTORY_SEPARATOR . 'server.log';

        $root = dirname(__DIR__, 2);
        $documentRoot = $root . DIRECTORY_SEPARATOR . 'tests' . DIRECTORY_SEPARATOR . 'fixtures';
        $router = $documentRoot . DIRECTORY_SEPARATOR . 'sapi-response.php';
        try {
            for ($attempt = 0; $attempt < 4; $attempt++) {
                $port = $this->availablePort();
                $url = 'http://127.0.0.1:' . $port;
                $this->process = proc_open(
                    [PHP_BINARY, '-S', '127.0.0.1:' . $port, '-t', $documentRoot, $router],
                    [
                        0 => ['file', DIRECTORY_SEPARATOR === '\\' ? 'NUL' : '/dev/null', 'r'],
                        1 => ['file', $this->logPath, 'ab'],
                        2 => ['file', $this->logPath, 'ab'],
                    ],
                    $pipes,
                    $root,
                );
                if (!is_resource($this->process)) {
                    continue;
                }
                $this->baseUrl = $url;

                for ($poll = 0; $poll < 30; $poll++) {
                    $ready = $this->tryRequest('/?case=ready');
                    if ($ready !== null && $ready['status'] === 200
                        && ($ready['headers']['x-test-ready'][0] ?? null) === 'yes'
                        && $ready['body'] === 'ready'
                    ) {
                        return;
                    }
                    $processStatus = proc_get_status($this->process);
                    if (!$processStatus['running']) {
                        break;
                    }
                    usleep(100_000);
                }
                $this->stopProcess();
            }

            $log = is_file($this->logPath) ? (string) file_get_contents($this->logPath) : '';
            throw new RuntimeException('The private PHP SAPI test server did not become ready. ' . $log);
        } catch (\Throwable $failure) {
            $this->close();
            throw $failure;
        }
    }

    /** @return array{status: int, headers: array<string, list<string>>, body: string} */
    public function request(string $path): array
    {
        $response = $this->tryRequest($path);
        if ($response === null) {
            throw new RuntimeException('The private PHP SAPI test server returned no HTTP response.');
        }

        return $response;
    }

    /** @return array{status: int, headers: array<string, list<string>>, body: string} */
    public function requestWithRawHeader(string $path, string $name, string $value = 'x'): array
    {
        if (preg_match("/^[!#$%&'*+.^_`|~0-9A-Za-z-]+$/D", $name) !== 1
            || preg_match('/[\x00-\x1f\x7f]/', $value) === 1
        ) {
            throw new RuntimeException('The raw SAPI test header is malformed.');
        }
        $port = parse_url($this->baseUrl, PHP_URL_PORT);
        if (!is_int($port)) {
            throw new RuntimeException('Could not determine the private SAPI test server port.');
        }
        $socket = stream_socket_client('tcp://127.0.0.1:' . $port, $errorCode, $errorMessage, 2.0);
        if ($socket === false) {
            throw new RuntimeException('Could not connect to the private SAPI test server: ' . $errorMessage, $errorCode);
        }
        stream_set_timeout($socket, 3);
        $request = 'GET ' . $path . " HTTP/1.1\r\nHost: 127.0.0.1\r\nConnection: close\r\n"
            . $name . ': ' . $value . "\r\n\r\n";
        $written = fwrite($socket, $request);
        if ($written !== strlen($request)) {
            fclose($socket);
            throw new RuntimeException('Could not write the complete raw SAPI test request.');
        }
        $rawResponse = stream_get_contents($socket);
        fclose($socket);
        if (!is_string($rawResponse)) {
            throw new RuntimeException('The private PHP SAPI test server returned no HTTP response.');
        }

        return $this->parseRawResponse($rawResponse);
    }

    public function close(): void
    {
        $this->stopProcess();
        if (is_file($this->logPath)) {
            unlink($this->logPath);
        }
        if (is_dir($this->temporaryDirectory)) {
            rmdir($this->temporaryDirectory);
        }
    }

    public function __destruct()
    {
        $this->close();
    }

    private function availablePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0', $errorCode, $errorMessage);
        if ($socket === false) {
            throw new RuntimeException('Could not reserve a local SAPI test port: ' . $errorMessage, $errorCode);
        }
        $address = stream_socket_get_name($socket, false);
        fclose($socket);
        if (!is_string($address) || !str_contains($address, ':')) {
            throw new RuntimeException('Could not determine the local SAPI test port.');
        }

        return (int) substr($address, strrpos($address, ':') + 1);
    }

    /** @return array{status: int, headers: array<string, list<string>>, body: string}|null */
    private function tryRequest(string $path): ?array
    {
        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'ignore_errors' => true,
                'follow_location' => 0,
                'timeout' => 0.5,
            ],
        ]);
        $http_response_header = [];
        $body = @file_get_contents($this->baseUrl . $path, false, $context);
        $lines = $http_response_header ?? [];
        $status = 0;
        $headers = [];
        foreach ($lines as $line) {
            if (preg_match('~^HTTP/\S+\s+(\d{3})\b~', $line, $matches) === 1) {
                $status = (int) $matches[1];
                continue;
            }
            $separator = strpos($line, ':');
            if ($separator === false) {
                continue;
            }
            $name = strtolower(substr($line, 0, $separator));
            $headers[$name][] = trim(substr($line, $separator + 1));
        }
        if ($status === 0 || ($body === false && $lines === [])) {
            return null;
        }

        return ['status' => $status, 'headers' => $headers, 'body' => $body === false ? '' : $body];
    }

    /** @return array{status: int, headers: array<string, list<string>>, body: string} */
    private function parseRawResponse(string $rawResponse): array
    {
        $separator = strpos($rawResponse, "\r\n\r\n");
        if ($separator === false) {
            throw new RuntimeException('The private PHP SAPI test server returned a malformed HTTP response.');
        }
        $headerLines = explode("\r\n", substr($rawResponse, 0, $separator));
        if (preg_match('~^HTTP/\S+\s+(\d{3})\b~', array_shift($headerLines) ?? '', $matches) !== 1) {
            throw new RuntimeException('The private PHP SAPI test server returned no HTTP status.');
        }
        $headers = [];
        foreach ($headerLines as $line) {
            $headerSeparator = strpos($line, ':');
            if ($headerSeparator === false) {
                continue;
            }
            $headerName = strtolower(substr($line, 0, $headerSeparator));
            $headers[$headerName][] = trim(substr($line, $headerSeparator + 1));
        }

        return [
            'status' => (int) $matches[1],
            'headers' => $headers,
            'body' => substr($rawResponse, $separator + 4),
        ];
    }

    private function stopProcess(): void
    {
        if (!is_resource($this->process)) {
            return;
        }
        $status = proc_get_status($this->process);
        if ($status['running']) {
            proc_terminate($this->process);
            $deadline = microtime(true) + 1.5;
            do {
                usleep(50_000);
                $status = proc_get_status($this->process);
            } while ($status['running'] && microtime(true) < $deadline);
        }
        proc_close($this->process);
        $this->process = null;
    }
}
