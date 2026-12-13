<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

if (getenv('EAT2GO_AUTO_MIGRATE') !== '1') {
    fwrite(STDERR, "Set EAT2GO_AUTO_MIGRATE=1 to run the database migration.\n");
    exit(1);
}

require_once __DIR__ . '/config.php';
db();
fwrite(STDOUT, "Database schema migration completed.\n");
