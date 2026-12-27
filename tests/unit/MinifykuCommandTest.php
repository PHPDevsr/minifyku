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

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\StreamFilterTrait;
use Config\Services;
use PHPDevsr\Minifyku\Commands\MinifyAll;
use PHPDevsr\Minifyku\Commands\MinifyCss;
use PHPDevsr\Minifyku\Commands\MinifyJs;
use PHPDevsr\Minifyku\Commands\PublishConfig;
use PHPDevsr\Minifyku\Minifyku;
use PHPUnit\Framework\Attributes\DataProvider;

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
}
