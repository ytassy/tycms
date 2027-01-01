<?php

declare(strict_types=1);

use YTassy\Tycms\Tests\Support\ExtensionApiSignatures;

require dirname(__DIR__) . '/tests/bootstrap.php';
require_once APP_ROOT . '/tests/Support/ExtensionApiSignatures.php';

$path = ExtensionApiSignatures::writeReference($argv[1] ?? null);

printf(
    "Signatures V1 écrites : %s (%d types)\n",
    $path,
    count(ExtensionApiSignatures::collect()),
);
