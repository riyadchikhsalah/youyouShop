<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../config/functions.php';

try {
    $generated = generateMissingMonthlyReports();
    fwrite(STDOUT, 'Generated ' . $generated . " missing monthly report(s)." . PHP_EOL);
} catch (Throwable $e) {
    fwrite(STDERR, 'Monthly report generation failed: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
