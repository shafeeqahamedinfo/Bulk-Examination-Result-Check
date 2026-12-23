<?php
/**
 * Automated Parser Test Suite (uses fictional test fixtures only)
 * Run via CLI: php tests/parser_test.php
 */

declare(strict_types=1);

require_once __DIR__ . '/../services/ResultParser.php';

$parser = new ResultParser();
$passed = 0;
$failed = 0;

function assertTest(bool $cond, string $label): void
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

// 1. Valid Engineering Result (8 subjects)
$engHtml = file_get_contents(__DIR__ . '/fixtures/engineering_valid.html');
$resEng = $parser->parse($engHtml, 'Engineering', 'TESTENG00001', 'fixture:engineering_valid.html');
assertTest($resEng['result_status'] === ResultParser::STATUS_AVAILABLE, 'Engineering status is RESULT AVAILABLE');
assertTest($resEng['overall_outcome'] === 'PASS', 'Engineering outcome is PASS');
assertTest(count($resEng['subjects']) === 8, 'Engineering parsed 8 subjects dynamically');
assertTest($resEng['arrear_count'] === 0, 'Engineering arrear count is 0');
assertTest($resEng['cgpa'] === 8.21, 'Engineering CGPA parsed (8.21)');

// 2. Valid Arts Result (6 subjects, 1 RA/Arrear)
$artsHtml = file_get_contents(__DIR__ . '/fixtures/arts_valid.html');
$resArts = $parser->parse($artsHtml, 'Arts', 'TESTART00001', 'fixture:arts_valid.html');
assertTest($resArts['result_status'] === ResultParser::STATUS_AVAILABLE, 'Arts status is RESULT AVAILABLE');
assertTest($resArts['overall_outcome'] === 'ARREAR', 'Arts outcome is ARREAR');
assertTest(count($resArts['subjects']) === 6, 'Arts parsed 6 subjects dynamically');
assertTest($resArts['arrear_count'] === 1, 'Arts arrear count is 1');

// 3. Fee Blocked
$feeHtml = file_get_contents(__DIR__ . '/fixtures/fee_blocked.html');
$resFee = $parser->parse($feeHtml, 'Engineering', 'TESTFEE00001', 'fixture:fee_blocked.html');
assertTest($resFee['result_status'] === ResultParser::STATUS_FEE_BLOCKED, 'Fee blocked status detected');
assertTest(str_contains($resFee['status_message'], 'Fee Payment Pending'), 'Fee blocked message matches requirement');

// 4. Withheld
$whHtml = file_get_contents(__DIR__ . '/fixtures/withheld.html');
$resWh = $parser->parse($whHtml, 'Arts', 'TESTWH000001', 'fixture:withheld.html');
assertTest($resWh['result_status'] === ResultParser::STATUS_WITHHELD, 'Withheld status detected');

// 5. Not Published
$npHtml = file_get_contents(__DIR__ . '/fixtures/not_published.html');
$resNp = $parser->parse($npHtml, 'Engineering', 'TESTNP000001', 'fixture:not_published.html');
assertTest($resNp['result_status'] === ResultParser::STATUS_NOT_PUBLISHED, 'Result not published detected');

// 6. Invalid Register Number
$invHtml = file_get_contents(__DIR__ . '/fixtures/invalid_reg.html');
$resInv = $parser->parse($invHtml, 'Engineering', 'BADREG000001', 'fixture:invalid_reg.html');
assertTest($resInv['result_status'] === ResultParser::STATUS_INVALID_REG, 'Invalid register number detected');

// 7. Empty / Technical Error (never classified as exam failure)
$resErr = $parser->parse('', 'Engineering', 'TESTERR00001', 'fixture:empty');
assertTest($resErr['result_status'] === ResultParser::STATUS_TECHNICAL_ERROR, 'Empty response -> TECHNICAL ERROR');
assertTest($resErr['overall_outcome'] === 'NA', 'Technical error is never classified as FAIL');

// 8. Unexpected Format -> Manual Verification Required
$resUnk = $parser->parse('<html><body><div>Unexpected portal layout</div></body></html>', 'Engineering', 'TESTUNK00001', 'fixture:unknown');
assertTest($resUnk['result_status'] === ResultParser::STATUS_MANUAL_VERIFICATION, 'Unexpected layout -> MANUAL VERIFICATION REQUIRED');

// 9. Official 9-Column Statement of Marks/Grades (Semester, Course Code, Course Name, Credit Hours, Grade Point, Credits, Grade/Mark, Result, Year)
$nineColHtml = '<html><body>
<table><tr><td><strong>Name:</strong></td><td>FICTIONAL STUDENT C</td></tr><tr><td><strong>Register Number:</strong></td><td>TEST9COL001</td></tr></table>
<table>
  <tr><td colspan="9"><strong>Statement of Marks/Grades</strong></td></tr>
  <tr><td>Semester</td><td>Course Code</td><td>Course Name</td><td>Credit Hours</td><td>Grade Point</td><td>Credits</td><td>Grade/ Mark</td><td>Result</td><td>Year</td></tr>
  <tr><td>5</td><td>CS501</td><td>Database Management Systems</td><td>4</td><td>9</td><td>4</td><td>A+</td><td>Pass</td><td>2026</td></tr>
  <tr><td>5</td><td>CS502</td><td>Operating Systems</td><td>3</td><td>0</td><td>0</td><td>RA</td><td>RA</td><td>2026</td></tr>
</table></body></html>';
$res9 = $parser->parse($nineColHtml, 'Engineering', 'TEST9COL001', 'fixture:9col');
assertTest($res9['result_status'] === ResultParser::STATUS_AVAILABLE, '9-col status is RESULT AVAILABLE');
assertTest(count($res9['subjects']) === 2, '9-col parsed 2 subjects');
assertTest($res9['subjects'][0]['semester'] === '5' && $res9['subjects'][0]['credit_hours'] === '4' && $res9['subjects'][0]['grade_point'] === '9' && $res9['subjects'][0]['credits'] === '4' && $res9['subjects'][0]['grade'] === 'A+' && $res9['subjects'][0]['exam_year'] === '2026', '9-col preserved all 9 columns separately without shifting');
assertTest($res9['arrear_count'] === 1, '9-col detected 1 arrear');

echo "\nSummary: $passed passed, $failed failed.\n";
exit($failed > 0 ? 1 : 0);
