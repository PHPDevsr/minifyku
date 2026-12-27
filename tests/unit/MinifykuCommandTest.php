<?php

declare(strict_types=1);

/**
 * This file is part of PHPDevsr/Minifyku.
 *
 * (c) 2025 Denny Septian Panggabean <xamidimura@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Tests\unit;

use CodeIgniter\CLI\CLI;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\Mock\MockInputOutput;
use CodeIgniter\Test\StreamFilterTrait;
use Config\Services;
use PHPDevsr\Minifyku\Commands\MinifyAll;
use PHPDevsr\Minifyku\Commands\MinifyCss;
use PHPDevsr\Minifyku\Commands\MinifyJs;
use PHPDevsr\Minifyku\Commands\PublishConfig;
use PHPDevsr\Minifyku\Minifyku;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use Symfony\Component\Process\Process;

/**
 * @internal
 */
final class MinifykuCommandTest extends CIUnitTestCase
{
    use StreamFilterTrait;

    /**
     * @param class-string<MinifyAll|MinifyCss|MinifyJs> $command
     * @param array<string, string>                      $options
     */
    #[DataProvider('provideMinifyCommandDeploysTheRequestedAssets')]
    public function testMinifyCommandDeploysTheRequestedAssets(
        string $command,
        array $options,
        string $mode,
        int $gzipLevel,
        string $successMessage,
    ): void {
        $minifyku = $this->createMock(Minifyku::class);
        $minifyku->expects($this->once())
            ->method('deploy')
            ->with($mode, $gzipLevel)
            ->willReturn(true);

        Services::injectMock('minifyku', $minifyku);

        try {
            (new $command())->run($options);
        } finally {
            Services::resetSingle('minifyku');
        }

        $output = $this->getStreamFilterBuffer();

        $this->assertStringContainsString('Finished in:', $output);
        $this->assertStringContainsString($successMessage, $output);
    }

    /**
     * @return iterable<string, array{class-string<MinifyAll|MinifyCss|MinifyJs>, array<string, string>, string, int, string}>
     */
    public static function provideMinifyCommandDeploysTheRequestedAssets(): iterable
    {
        yield 'all with default compression' => [MinifyAll::class, [], 'all', 0, 'All files were successfully generated.'];

        yield 'CSS with gzip' => [MinifyCss::class, ['gzip' => '6'], 'css', 6, 'All files CSS were successfully generated.'];

        yield 'JavaScript with gzip' => [MinifyJs::class, ['gzip' => '9'], 'js', 9, 'All files JS were successfully generated.'];
    }

    /**
     * @param class-string<MinifyAll|MinifyCss|MinifyJs> $command
     */
    #[DataProvider('provideMinifyCommandReportsDeploymentFailure')]
    public function testMinifyCommandReportsDeploymentFailure(string $command): void
    {
        $process = $this->runCommandInProcess(
            <<<'PHP'
                $minifyku = new class (new \PHPDevsr\Minifyku\Config\Minifyku()) extends \PHPDevsr\Minifyku\Minifyku {
                    public function deploy(string $mode = 'all', int $levelGzip = 0): bool
                    {
                        return false;
                    }

                    public function getError(): string
                    {
                        return 'Could not deploy assets.';
                    }
                };
                \Config\Services::injectMock('minifyku', $minifyku);
                (new $argv[1]())->run([]);
                echo 'Command returned after deployment failure.';
                PHP,
            [$command],
        );

        $this->assertStringContainsString('Could not deploy assets.', $process->getErrorOutput());
        $this->assertSame('', $process->getOutput());
    }

    /**
     * @return iterable<string, array{class-string<MinifyAll|MinifyCss|MinifyJs>}>
     */
    public static function provideMinifyCommandReportsDeploymentFailure(): iterable
    {
        yield 'all' => [MinifyAll::class];

        yield 'CSS' => [MinifyCss::class];

        yield 'JavaScript' => [MinifyJs::class];
    }

    public function testMinifyAllReportsExceptionCaughtDuringDeployment(): void
    {
        $process = $this->runCommandInProcess(
            <<<'PHP'
                $config = new \PHPDevsr\Minifyku\Config\Minifyku();
                $minifyku = new class ($config) extends \PHPDevsr\Minifyku\Minifyku {
                    protected function deployFiles(
                        string $fileType,
                        array $assets,
                        string $dir,
                        ?string $minDir = null,
                        int $levelGzip = 0,
                    ): array {
                        throw new \PHPDevsr\Minifyku\Exceptions\MinifykuException('Minification failed for this asset.');
                    }
                };
                \Config\Services::injectMock('minifyku', $minifyku);
                (new \PHPDevsr\Minifyku\Commands\MinifyAll())->run([]);
                echo 'Command returned after the exception.';
                PHP,
            [],
        );

        $this->assertSame('Minification failed for this asset.', trim($process->getErrorOutput()));
        $this->assertSame('', $process->getOutput());
    }

    public function testPublishConfigPreparesAnApplicationConfigExtendingThePackageConfig(): void
    {
        $command = $this->createPartialMock(PublishConfig::class, ['writeFile']);
        $command->expects($this->once())
            ->method('writeFile')
            ->with(
                'Config/Minifyku.php',
                $this->callback(static function (string $content): bool {
                    self::assertStringContainsString('namespace Config;', $content);
                    self::assertStringContainsString('use PHPDevsr\Minifyku\Config\Minifyku as MinifykuConfig;', $content);
                    self::assertStringContainsString('class Minifyku extends MinifykuConfig', $content);

                    return true;
                }),
            );

        $command->run([]);

        $this->assertStringContainsString('Config file was successfully generated.', $this->getStreamFilterBuffer());
    }

    #[DataProvider('providePublishConfigCreatesTheFileAndHonorsOverwriteConfirmation')]
    public function testPublishConfigCreatesTheFileAndHonorsOverwriteConfirmation(bool $confirm): void
    {
        helper('filesystem');

        $directory = 'minifyku-test-' . bin2hex(random_bytes(8));
        $path      = $directory . '/Minifyku.php';
        $file      = APPPATH . $path;
        $writer    = new ReflectionMethod(PublishConfig::class, 'writeFile');
        $command   = new PublishConfig();
        $original  = "<?php\n// Original config\n";
        $updated   = "<?php\n// Updated config\n";

        try {
            $writer->invoke($command, $path, $original);

            $this->assertFileExists($file);
            $this->assertSame($original, file_get_contents($file));
            $this->assertStringContainsString('Created:', $this->getStreamFilterBuffer());

            if ($confirm) {
                $inputOutput = new MockInputOutput();
                $inputOutput->setInputs(['y']);
                CLI::setInputOutput($inputOutput);

                $writer->invoke($command, $path, $updated);

                $this->assertSame($updated, file_get_contents($file));
            } else {
                $process = $this->runCommandInProcess(
                    <<<'PHP'
                        helper('filesystem');
                        $command = new class ($argv[1]) extends \PHPDevsr\Minifyku\Commands\PublishConfig {
                            public function __construct(private readonly string $directory)
                            {
                            }

                            protected function writeFile(string $path, string $content): void
                            {
                                parent::writeFile($this->directory . '/' . basename($path), $content);
                            }
                        };
                        $command->run([]);
                        echo 'Command returned after cancellation.';
                        PHP,
                    [$directory],
                    'n' . PHP_EOL,
                );

                $this->assertStringContainsString('do you want to replace it?', $process->getOutput());
                $this->assertStringNotContainsString('Config file was successfully generated.', $process->getOutput());
                $this->assertStringNotContainsString('Command returned after cancellation.', $process->getOutput());
                $this->assertSame('[-] Cancelled', trim($process->getErrorOutput()));
                $this->assertSame($original, file_get_contents($file));
            }
        } finally {
            CLI::resetInputOutput();

            if (is_file($file)) {
                unlink($file);
            }

            if (is_dir(APPPATH . $directory)) {
                rmdir(APPPATH . $directory);
            }
        }
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function providePublishConfigCreatesTheFileAndHonorsOverwriteConfirmation(): iterable
    {
        yield 'accept replacement' => [true];

        yield 'decline replacement' => [false];
    }

    /**
     * @param list<string> $arguments
     */
    private function runCommandInProcess(string $script, array $arguments, ?string $input = null): Process
    {
        $bootstrap = "require 'vendor/codeigniter4/framework/system/Test/bootstrap.php';\n";
        $process   = new Process(
            [PHP_BINARY, '-r', $bootstrap . $script, '--', ...$arguments],
            dirname(__DIR__, 2),
            ['NO_COLOR' => '1'],
        );
        $process->setInput($input);
        $process->mustRun();

        return $process;
    }
}
