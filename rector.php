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

use Rector\Caching\ValueObject\Storage\FileCacheStorage;
use Rector\Config\RectorConfig;
use Rector\Privatization\Rector\Property\PrivatizeFinalClassPropertyRector;
use Rector\Renaming\Rector\ConstFetch\RenameConstantRector;
use Rector\TypeDeclaration\Rector\Property\TypedPropertyFromAssignsRector;
use Rector\TypeDeclaration\Rector\StmtsAwareInterface\SafeDeclareStrictTypesRector;

return RectorConfig::configure()
    ->withPhpSets(php83: true)
    ->withPreparedSets(deadCode: true, codeQuality: true, codingStyle: true, phpunitCodeQuality: true, typeDeclarations: true)
    ->withAutoloadPaths([
        __DIR__ . '/vendor/autoload.php',
    ])
    ->withComposerBased(phpunit: true)
    ->withParallel(200, 16, 16)
    ->withCache(
        // Github action cache or local
        is_dir('/tmp') ? '/tmp/rector' : null,
        FileCacheStorage::class,
    )
    // paths to refactor; solid alternative to CLI arguments
    ->withPaths([
        __DIR__ . '/src',
        __DIR__ . '/tests',
    ])
    // do you need to include constants, class aliases or custom autoloader? files listed will be executed
    ->withBootstrapFiles([
        realpath(getcwd()) . '/vendor/codeigniter4/framework/system/Test/bootstrap.php',
    ])
    ->withPHPStanConfigs([
        __DIR__ . '/phpstan.neon.dist',
        __DIR__ . '/vendor/codeigniter/phpstan-codeigniter/extension.neon',
        __DIR__ . '/vendor/phpstan/phpstan-strict-rules/rules.neon',
    ])
    ->withImportNames(removeUnusedImports: true)
    ->withSkip([
        SafeDeclareStrictTypesRector::class,
    ])
    ->withRules([
        PrivatizeFinalClassPropertyRector::class,
        TypedPropertyFromAssignsRector::class,
    ])
    ->withConfiguredRule(RenameConstantRector::class, [
        'FILTER_DEFAULT' => 'FILTER_UNSAFE_RAW',
    ]);
