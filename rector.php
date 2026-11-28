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
    // PHP 8.2 language-level migration set - the package installs from 8.2 up, so
    // rector must not introduce typed class constants (8.3) or new-without-parentheses
    // (8.4), both of which are parse errors there.
    ->withPhpSets(php82: true)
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
    // every line the package accepts - 11 through 13, because 11 is the newest that
    // still runs on PHP 8.2. Renaming a call to an API the floor does not have would
    // turn the 8.2 jobs red, which is how this rule first surfaced: it rewrites
    // expectExceptionMessage() to expectExceptionMessageIsOrContains(), which
    // PHPUnit 13 added (11.5 and 12.5 lack it). The old name is deprecated in 13 but
    // present in all three.
    //
    // Rector 2.8 rewrites `\dirname(__DIR__).'/x'` to `__DIR__.'/../x'`. The asset
    // paths feed K_PATH_FONTS and the engine's local-file sandbox, which rejects any
    // path containing `..` ("Invalid font ifile"), so they must stay normalized.
    ->withSkip([
        RenameMethodRector::class => [__DIR__ . '/tests'],
        DirnameDirConcatStringToDirectStringPathRector::class,
    ]);
