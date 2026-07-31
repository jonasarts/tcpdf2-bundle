<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;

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
    );
