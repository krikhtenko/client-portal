<?php

declare(strict_types=1);

if ($argc < 2) {
    fwrite(STDERR, "Usage: php scripts/password_hash.php 'plain-password'\n");
    exit(1);
}

echo password_hash($argv[1], PASSWORD_ARGON2ID) . PHP_EOL;
