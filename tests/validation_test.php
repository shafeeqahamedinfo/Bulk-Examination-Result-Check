<?php
/**
 * Automated Validation & Bulk Input Test Suite
 * Run via CLI: php tests/validation_test.php
 */

declare(strict_types=1);

require_once __DIR__ . '/../services/ResultValidator.php';

$passed = 0;
$failed = 0;

function assertVal(bool $cond, string $label): void
{
    global $passed, $failed;
    if ($cond) {
        echo "[PASS] $label\n";
        $passed++;
    } else {
        echo "[FAIL] $label\n";
        $failed++;
    }
}

// 1. Faculty validation
assertVal(ResultValidator::validateFaculty('Engineering') === true, 'Engineering faculty accepted');
assertVal(ResultValidator::validateFaculty('Arts') === true, 'Arts faculty accepted');
assertVal(ResultValidator::validateFaculty('UnknownFaculty') === false, 'Unsupported faculty rejected');

// 2. Bulk 105 register numbers + duplicates + invalid entries
$lines = [];
for ($i = 1; $i <= 105; $i++) {
    $lines[] = sprintf('21131010%04d', $i);
}
$lines[] = '211310100001'; // duplicate
$lines[] = '211310100002'; // duplicate
$lines[] = 'BAD!';         // invalid

$parsed = ResultValidator::parseBulkInput(implode("\n", $lines));
assertVal(count($parsed['valid']) === 105, 'Parsed 105 unique valid register numbers');
assertVal($parsed['duplicates_removed'] === 2, 'Removed 2 duplicate register numbers');
assertVal(count($parsed['invalid']) === 1, 'Detected 1 invalid register number');

// 3. Copy-paste mixed separators (comma, tab, space, newline)
$mixed = "211310101001, 211310101002\t211310101003\n211310101004;211310101001";
$parsedMixed = ResultValidator::parseBulkInput($mixed);
assertVal(count($parsedMixed['valid']) === 4 && $parsedMixed['duplicates_removed'] === 1, 'Mixed separators parsed and deduplicated');

// 4. CSV file import
$tmpCsv = tempnam(sys_get_temp_dir(), 'au_csv_');
file_put_contents($tmpCsv, "Register_Number\n211310101010\n211310101011\n211310101010\n");
$csvParsed = ResultValidator::parseCsvFile($tmpCsv);
unlink($tmpCsv);
assertVal(count($csvParsed['valid']) === 2 && $csvParsed['duplicates_removed'] === 1, 'CSV import skipped header and deduplicated');

echo "\nSummary: $passed passed, $failed failed.\n";
exit($failed > 0 ? 1 : 0);
