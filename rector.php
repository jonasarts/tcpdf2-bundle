<?php

declare(strict_types=1);

use Rector\CodeQuality\Rector\Concat\DirnameDirConcatStringToDirectStringPathRector;
use Rector\Config\RectorConfig;
use Rector\Renaming\Rector\MethodCall\RenameMethodRector;

return RectorConfig::configure()
    ->withPaths([
        __DIR__ . '/src',
        __DIR__ . '/tests',
        __DIR__ . '/tools',
    ])
    ->withRootFiles()
    // PHP 8.3 language level: the bundle supports PHP >= 8.3, so no 8.4-only
    // syntax (e.g. `new Foo()->bar()` without parentheses) may be introduced.
    ->withPhpSets(php83: true)
    // Generic quality / dead-code / coding-style sets.
    ->withPreparedSets(
        deadCode: true,
        codeQuality: true,
        codingStyle: true,
    )
    // Framework sets are applied automatically based on installed composer
    // versions. Symfony & PHPUnit rules activate once the optional extension
    // packages (rector/rector-symfony, rector/rector-phpunit) are present;
    // harmless no-op otherwise.
    ->withComposerBased(
        phpunit: true,
        symfony: true,
    )
    // The PHPUnit set follows the *installed* PHPUnit, but the tests have to run on
    // every line the package accepts - 12 and 13, because 12 is the newest that
    // still runs on PHP 8.3. Renaming a call to an API the floor does not have would
    // turn the 8.3 jobs red: e.g. expectExceptionMessage() is rewritten to
    // expectExceptionMessageIsOrContains(), which only PHPUnit 13 has (the old name
    // is deprecated in 13 but present in both).
    //
    // Rector 2.8 rewrites `\dirname(__DIR__).'/x'` to `__DIR__.'/../x'`. The asset
    // paths feed K_PATH_FONTS and the engine's local-file sandbox, which rejects any
    // path containing `..` ("Invalid font ifile"), so they must stay normalized.
    ->withSkip([
        RenameMethodRector::class => [__DIR__ . '/tests'],
        DirnameDirConcatStringToDirectStringPathRector::class,
    ]);
