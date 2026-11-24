<?php

declare(strict_types=1);

/*
 * Fails when any method has a CRAP score at or above the limit (code-quality: CRAP < 10).
 * PHPUnit writes the Crap4J report but never fails on it; this script does.
 *
 * Usage: php tools/crap-check.php <crap4j.xml> [limit=10]
 */

$report = $argv[1] ?? throw new InvalidArgumentException('Usage: php tools/crap-check.php <crap4j.xml> [limit]');
$limit = (float) ($argv[2] ?? 10);

$xml = is_file($report) ? simplexml_load_file($report) : false;
if (false === $xml) {
    fwrite(STDERR, sprintf("Cannot read the Crap4J report %s.\n", $report));
    exit(2);
}

$offenders = [];
foreach ($xml->methods->method as $method) {
    $crap = (float) $method->crap;
    if ($crap >= $limit) {
        $offenders[] = sprintf('  %6.1f  %s::%s (complexity %s, coverage %s%%)', $crap, $method->className, $method->methodName, $method->complexity, $method->coverage);
    }
}

if ([] === $offenders) {
    printf("CRAP: all %d methods below %s.\n", count($xml->methods->method), $limit);
    exit(0);
}

fwrite(STDERR, sprintf("CRAP: %d method(s) at or above %s — split, test, or both:\n%s\n", count($offenders), $limit, implode("\n", $offenders)));
exit(1);
