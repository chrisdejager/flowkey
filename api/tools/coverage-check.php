<?php

declare(strict_types=1);

/*
 * Fails when a line of api/src is run by no test (Chris, 2026-12-30: 100% by all PHPUnit tests together; mutation
 * testing covers only what the unit tests cover, so this is what proves the rest is tested at all). What is left out is
 * in phpunit.dist.xml, <source><exclude>, and nowhere else.
 *
 * Usage: php tools/coverage-check.php <clover.xml>
 */

$report = $argv[1] ?? throw new InvalidArgumentException('Usage: php tools/coverage-check.php <clover.xml>');

$xml = is_file($report) ? simplexml_load_file($report) : false;
if (false === $xml) {
    fwrite(STDERR, sprintf("Cannot read the Clover report %s.\n", $report));
    exit(2);
}

$lines = 0;
$uncovered = [];
foreach ($xml->xpath('//file') ?: [] as $file) {
    // Every entry, not only type="stmt": Clover names a method's first line type="method" and leaves its stmt entry out,
    // so a method written on one line has no other.
    foreach ($file->xpath('line') ?: [] as $line) {
        ++$lines;
        if (0 === (int) $line['count']) {
            $uncovered[] = sprintf('  %s:%s', $file['name'], $line['num']);
        }
    }
}

if (0 === $lines) {
    fwrite(STDERR, sprintf("The Clover report %s holds no lines.\n", $report));
    exit(2);
}
if ([] === $uncovered) {
    printf("Coverage: every line run by a test (%d entries in the report).\n", $lines);
    exit(0);
}

fwrite(STDERR, sprintf("Coverage: %d lines run by no test — test them or remove them:\n%s\n", count($uncovered), implode("\n", $uncovered)));
exit(1);
