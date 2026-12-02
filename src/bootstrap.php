<?php

declare(strict_types=1);

(static function (): void {
    $files = [
        __DIR__ . '/Internal/Sql/functions.php',
        __DIR__ . '/Internal/functions.php',
        __DIR__ . '/Config/functions.php',
    ];

    foreach ($files as $file) {
        require_once $file;
    }
})();
