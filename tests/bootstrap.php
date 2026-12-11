<?php

declare(strict_types=1);

// Unit tests need only ucp-php-sdk/core and PHPUnit: `vendor/` inside a project, `.unit/vendor/` when the
// dependencies were installed with composer.unit.json (no Shopware).
foreach ([__DIR__.'/../vendor/autoload.php', __DIR__.'/../.unit/vendor/autoload.php'] as $autoload) {
    if (is_file($autoload)) {
        require $autoload;

        return;
    }
}

fwrite(\STDERR, "Install the test dependencies first: COMPOSER=composer.unit.json php composer.phar install\n");
exit(1);
