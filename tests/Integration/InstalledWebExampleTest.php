<?php

declare(strict_types=1);

namespace GouveaTech\Http\Tests\Integration;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;

final class InstalledWebExampleTest extends TestCase
{
    public function testInstalledFrontControllerLoadsTheConsumerAutoloader(): void
    {
        $projectRoot = dirname(__DIR__, 2);
        $exampleRoot = is_file($projectRoot . '/src/Kernel/HttpKernel.php')
            ? $projectRoot . '/examples/web'
            : $projectRoot . '/vendor/gouveatech/http/examples/web';
        self::assertFileExists($exampleRoot . '/public/index.php');

        $temporaryRoot = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gt-http-installed-example-' . bin2hex(random_bytes(8));
        if (!mkdir($temporaryRoot)) {
            throw new RuntimeException('Could not create the isolated consumer directory.');
        }

        try {
            $consumerVendor = $temporaryRoot . DIRECTORY_SEPARATOR . 'vendor';
            $installedExample = $consumerVendor . DIRECTORY_SEPARATOR . 'gouveatech' . DIRECTORY_SEPARATOR . 'http'
                . DIRECTORY_SEPARATOR . 'examples' . DIRECTORY_SEPARATOR . 'web';
            $files = [
                'config/app.php',
                'public/index.php',
                'src/DemoRequestContext.php',
                'src/ProductCatalog.php',
                'src/ProductController.php',
                'src/RequestContextMiddleware.php',
            ];

            foreach ($files as $relativePath) {
                $source = $exampleRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
                $destination = $installedExample . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
                $destinationDirectory = dirname($destination);
                if (!is_dir($destinationDirectory) && !mkdir($destinationDirectory, 0777, true) && !is_dir($destinationDirectory)) {
                    throw new RuntimeException('Could not create an example fixture directory.');
                }
                if (!copy($source, $destination)) {
                    throw new RuntimeException('Could not copy a distributed example file.');
                }
            }

            $consumerAutoloader = $consumerVendor . DIRECTORY_SEPARATOR . 'autoload.php';
            $autoloadSource = $projectRoot . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';
            if (file_put_contents($consumerAutoloader, "<?php\nrequire " . var_export($autoloadSource, true) . ";\n") === false) {
                throw new RuntimeException('Could not create the isolated consumer autoloader.');
            }

            $index = $installedExample . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'index.php';
            $code = '$_SERVER = ' . var_export([
                'REQUEST_METHOD' => 'GET',
                'REQUEST_URI' => '/',
                'HTTP_HOST' => 'localhost',
                'SERVER_PROTOCOL' => 'HTTP/1.1',
            ], true) . '; $_GET = $_POST = $_COOKIE = $_FILES = []; require ' . var_export($index, true) . ';';
            $process = proc_open(
                [PHP_BINARY, '-r', $code],
                [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $pipes,
                $temporaryRoot,
            );
            if (!is_resource($process)) {
                throw new RuntimeException('Could not start the installed example process.');
            }

            fclose($pipes[0]);
            $output = stream_get_contents($pipes[1]);
            $errorOutput = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            $exitCode = proc_close($process);

            self::assertSame(0, $exitCode, is_string($errorOutput) ? $errorOutput : 'The example returned no error output.');
            self::assertStringContainsString('GouveaTech HTTP demo', is_string($output) ? $output : '');
        } finally {
            $this->removeDirectory($temporaryRoot);
        }
    }

    private function removeDirectory(string $directory): void
    {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($iterator as $item) {
            if ($item->isDir()) {
                rmdir($item->getPathname());
            } else {
                unlink($item->getPathname());
            }
        }
        rmdir($directory);
    }
}
