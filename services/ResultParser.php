<?php
/**
 * ResultParser
 * Parses official Annamalai University result responses (HTML or structured JSON)
 * with separate parsing strategies for Engineering and Arts faculties.
 */

declare(strict_types=1);

class ResultParser
{
    public const STATUS_AVAILABLE           = 'RESULT AVAILABLE';
    public const STATUS_FEE_BLOCKED         = 'FEE BLOCKED';
    public const STATUS_WITHHELD            = 'RESULT WITHHELD';
    public const STATUS_NOT_PUBLISHED       = 'RESULT NOT PUBLISHED';
    public const STATUS_INVALID_REG         = 'INVALID REGISTER NUMBER';
    public const STATUS_TECHNICAL_ERROR     = 'TECHNICAL ERROR';
    public const STATUS_MANUAL_VERIFICATION = 'MANUAL VERIFICATION REQUIRED';

    public const FEE_STATUS_NONE        = 'No Fee Due';
    public const FEE_STATUS_DUE         = 'Fee Due';
    public const FEE_STATUS_PARTIAL     = 'Fee Partially Paid';
    public const FEE_STATUS_PENDING     = 'Fee Payment Pending';
    public const FEE_STATUS_UNAVAILABLE = 'Fee Information Unavailable';

    /**
     * Parse raw response body according to faculty.
     *
     * @return array<string, mixed>
     */
    public function parse(string $rawBody, string $faculty, string $registerNumber, string $sourceRef = ''): array
    {
        $trimmed = trim($rawBody);
        if ($trimmed === '') {
            return $this->buildStatusResult(
                self::STATUS_TECHNICAL_ERROR,
                $registerNumber,
                $faculty,
                'Empty response received from portal.',
                $sourceRef
            );
        }

        // Check for JSON response first (e.g., if portal returns JSON or structured API/fixture)
        if ($trimmed[0] === '{') {
            $decoded = json_decode($trimmed, true);
            if (is_array($decoded)) {
                return $this->parseStructuredJson($decoded, $faculty, $registerNumber, $sourceRef);
            }
        }

        // Detect explicit restriction / error / unpublished / invalid states in HTML text
        $plainText = $this->normalizeText(strip_tags($rawBody));

        if ($this->containsCaptchaOrBotBlock($plainText, $rawBody)) {
            return $this->buildStatusResult(
                self::STATUS_MANUAL_VERIFICATION,
                $registerNumber,
                $faculty,
                'Portal requires interactive verification (CAPTCHA/anti-bot check). Automated access paused; use manual upload.',
                $sourceRef
            );
        }

        // Pre-extract student metadata & fee details if HTML DOM is present
        $meta = [];
        $feeInfo = [];
        $dom = $this->loadDom($rawBody);
        $xpath = $dom !== null ? new DOMXPath($dom) : null;
        if ($xpath !== null) {
            $meta = $this->extractMetadataFromDom($xpath, $registerNumber, $faculty);
            $feeInfo = $this->extractFeeDetailsFromDom($xpath, $plainText);
        }

        $hasFeeDue = $this->isFeeBlocked($plainText)
            || in_array($feeInfo['fee_status'] ?? '', [self::FEE_STATUS_DUE, self::FEE_STATUS_PARTIAL, self::FEE_STATUS_PENDING], true);

        if ($hasFeeDue) {
            $subjects = $xpath !== null ? $this->extractSubjectsFromTables($xpath) : [];
            if (!empty($subjects)) {
                // Scenario B: Fee due with examination results ALSO available
                return $this->finalizeAvailableResult($meta, $subjects, $faculty, $registerNumber, $sourceRef, $feeInfo);
            }
            // Scenario C: Fee due with examination results restricted
            return $this->buildStatusResult(
                self::STATUS_FEE_BLOCKED,
                $registerNumber,
                $faculty,
                'Not Available – Fee Restriction',
                $sourceRef,
                $meta,
                $feeInfo
            );
        }

        if ($this->isWithheld($plainText)) {
            return $this->buildStatusResult(
                self::STATUS_WITHHELD,
                $registerNumber,
                $faculty,
                'Result Withheld by University Examination Cell.',
                $sourceRef,
                $meta,
                $feeInfo
            );
        }

        if ($this->isInvalidRegisterNumber($plainText)) {
            return $this->buildStatusResult(
                self::STATUS_INVALID_REG,
                $registerNumber,
                $faculty,
                'Invalid Register Number or Record Not Found.',
                $sourceRef,
                $meta,
                $feeInfo
            );
        }

        if ($this->isNotPublished($plainText)) {
            return $this->buildStatusResult(
                self::STATUS_NOT_PUBLISHED,
                $registerNumber,
                $faculty,
                'Examination result is not yet published.',
                $sourceRef,
                $meta,
                $feeInfo
            );
        }

        // Faculty-specific HTML DOM parsing
        if (stripos($faculty, 'Engineering') !== false || stripos($faculty, 'ENGG') === 0) {
            return $this->parseEngineeringHtml($rawBody, $registerNumber, $sourceRef, $feeInfo);
        }

        return $this->parseArtsHtml($rawBody, $registerNumber, $sourceRef, $feeInfo);
    }

    /**
     * Engineering HTML Parser
     * Handles Engineering table layouts (Subject Code, Subject Name, Internal, External, Total, Grade, Result).
     */
    private function parseEngineeringHtml(string $html, string $registerNumber, string $sourceRef, array $feeInfo = []): array
    {
        $dom = $this->loadDom($html);
        if ($dom === null) {
            return $this->buildStatusResult(
                self::STATUS_MANUAL_VERIFICATION,
                $registerNumber,
                'Engineering',
                'Unable to parse Engineering HTML response.',
                $sourceRef,
                [],
                $feeInfo
            );
        }

        $xpath = new DOMXPath($dom);
        $meta = $this->extractMetadataFromDom($xpath, $registerNumber, 'Engineering');
        $subjects = $this->extractSubjectsFromTables($xpath);

        if (empty($subjects)) {
            if ($meta['student_name'] !== null || stripos($html, 'Statement of Marks') !== false) {
                return $this->buildStatusResult(
                    self::STATUS_NOT_PUBLISHED,
                    $registerNumber,
                    'Engineering',
                    'Student record found, but no subject results are published in Statement of Marks/Grades yet.',
                    $sourceRef,
                    $meta,
                    $feeInfo
                );
            }
            return $this->buildStatusResult(
                self::STATUS_MANUAL_VERIFICATION,
                $registerNumber,
                'Engineering',
                'No subject rows detected in Engineering result page.',
                $sourceRef,
                $meta,
                $feeInfo
            );
        }

        return $this->finalizeAvailableResult($meta, $subjects, 'Engineering', $registerNumber, $sourceRef, $feeInfo);
    }

    /**
     * Arts HTML Parser
     * Handles Arts/Science/Humanities layouts (Part/Course Code, Title, CIA/Internal, ESE/External, Total, Grade/Status).
     */
    private function parseArtsHtml(string $html, string $registerNumber, string $sourceRef, array $feeInfo = []): array
    {
        $dom = $this->loadDom($html);
        if ($dom === null) {
            return $this->buildStatusResult(
                self::STATUS_MANUAL_VERIFICATION,
                $registerNumber,
                'Arts',
                'Unable to parse Arts HTML response.',
                $sourceRef,
                [],
                $feeInfo
            );
        }

        $xpath = new DOMXPath($dom);
        $meta = $this->extractMetadataFromDom($xpath, $registerNumber, 'Arts');
        $subjects = $this->extractSubjectsFromTables($xpath);

        if (empty($subjects)) {
            if ($meta['student_name'] !== null || stripos($html, 'Statement of Marks') !== false) {
                return $this->buildStatusResult(
                    self::STATUS_NOT_PUBLISHED,
                    $registerNumber,
                    'Arts',
                    'Student record found, but no subject results are published in Statement of Marks/Grades yet.',
                    $sourceRef,
                    $meta,
                    $feeInfo
                );
            }
            return $this->buildStatusResult(
                self::STATUS_MANUAL_VERIFICATION,
                $registerNumber,
                'Arts',
                'No subject rows detected in Arts result page.',
                $sourceRef,
                $meta,
                $feeInfo
            );
        }

        return $this->finalizeAvailableResult($meta, $subjects, 'Arts', $registerNumber, $sourceRef, $feeInfo);
    }

    /**
     * Parse structured JSON (for official JSON endpoints or test fixtures).
     */
    private function parseStructuredJson(array $data, string $faculty, string $registerNumber, string $sourceRef): array
    {
        $status = strtoupper(trim((string)($data['result_status'] ?? '')));
        $validStatuses = [
            self::STATUS_AVAILABLE,
            self::STATUS_FEE_BLOCKED,
            self::STATUS_WITHHELD,
            self::STATUS_NOT_PUBLISHED,
            self::STATUS_INVALID_REG,
            self::STATUS_TECHNICAL_ERROR,
            self::STATUS_MANUAL_VERIFICATION,
        ];

        if ($status !== '' && $status !== self::STATUS_AVAILABLE && in_array($status, $validStatuses, true)) {
            return $this->buildStatusResult(
                $status,
                $registerNumber,
                $faculty,
                (string)($data['status_message'] ?? $status),
                $sourceRef
            );
        }

        $subjects = [];
        foreach (($data['subjects'] ?? []) as $sub) {
            if (!is_array($sub)) {
                continue;
            }
            $subjects[] = [
                'semester'       => isset($sub['semester']) && $sub['semester'] !== '' ? trim((string)$sub['semester']) : null,
                'subject_code'   => trim((string)($sub['subject_code'] ?? $sub['course_code'] ?? '')),
                'subject_name'   => trim((string)($sub['subject_name'] ?? $sub['course_name'] ?? '')),
                'credit_hours'   => isset($sub['credit_hours']) && $sub['credit_hours'] !== '' ? trim((string)$sub['credit_hours']) : null,
                'grade_point'    => isset($sub['grade_point']) && $sub['grade_point'] !== '' ? trim((string)$sub['grade_point']) : null,
                'credits'        => isset($sub['credits']) && $sub['credits'] !== '' ? trim((string)$sub['credits']) : null,
                'internal_marks' => isset($sub['internal_marks']) && $sub['internal_marks'] !== '' ? (float)$sub['internal_marks'] : null,
                'external_marks' => isset($sub['external_marks']) && $sub['external_marks'] !== '' ? (float)$sub['external_marks'] : null,
                'total_marks'    => isset($sub['total_marks']) && $sub['total_marks'] !== '' ? (float)$sub['total_marks'] : null,
                'grade'          => isset($sub['grade']) ? trim((string)$sub['grade']) : (isset($sub['grade_mark']) ? trim((string)$sub['grade_mark']) : null),
                'subject_status' => $this->normalizeSubjectStatus((string)($sub['subject_status'] ?? $sub['result'] ?? 'Unknown')),
                'exam_year'      => isset($sub['exam_year']) && $sub['exam_year'] !== '' ? trim((string)$sub['exam_year']) : (isset($sub['year']) && $sub['year'] !== '' ? trim((string)$sub['year']) : null),
            ];
        }

        if (empty($subjects)) {
            return $this->buildStatusResult(
                self::STATUS_MANUAL_VERIFICATION,
                $registerNumber,
                $faculty,
                'Structured response contained no subject entries.',
                $sourceRef
            );
        }

        $meta = [
            'register_number'           => $data['register_number'] ?? $registerNumber,
            'student_name'              => $data['student_name'] ?? null,
            'degree_programme'          => $data['degree_programme'] ?? null,
            'department'                => $data['department'] ?? null,
            'semester'                  => $data['semester'] ?? null,
            'exam_session'              => $data['exam_session'] ?? null,
            'total_marks'               => isset($data['total_marks']) ? (float)$data['total_marks'] : null,
            'maximum_marks'             => isset($data['maximum_marks']) ? (float)$data['maximum_marks'] : null,
            'overall_grade'             => $data['overall_grade'] ?? null,
            'cgpa'                      => isset($data['cgpa']) ? (float)$data['cgpa'] : null,
            'gpa'                       => isset($data['gpa']) ? (float)$data['gpa'] : null,
            'previous_semester_details' => $data['previous_semester_details'] ?? null,
        ];

        return $this->finalizeAvailableResult($meta, $subjects, $faculty, $registerNumber, $sourceRef);
    }

    /**
     * Build final RESULT AVAILABLE payload without inventing missing fields.
     */
    private function finalizeAvailableResult(array $meta, array $subjects, string $faculty, string $registerNumber, string $sourceRef, array $feeInfo = []): array
    {
        $arrearCount = 0;
        $computedTotal = 0.0;
        $hasTotalMarks = false;

        foreach ($subjects as $sub) {
            $st = strtoupper((string)$sub['subject_status']);
            if (in_array($st, ['FAIL', 'RA', 'ARREAR', 'ABSENT', 'AB', 'U', 'F'], true)) {
                $arrearCount++;
            }
            if ($sub['total_marks'] !== null) {
                $computedTotal += (float)$sub['total_marks'];
                $hasTotalMarks = true;
            }
        }

        $totalMarks = $meta['total_marks'] ?? ($hasTotalMarks ? $computedTotal : null);
        $overallOutcome = $arrearCount > 0 ? 'ARREAR' : 'PASS';
        // If all subjects failed or overall explicitly says Fail
        $failCount = 0;
        foreach ($subjects as $sub) {
            $st = strtoupper((string)$sub['subject_status']);
            if (in_array($st, ['FAIL', 'RA', 'ARREAR', 'ABSENT', 'AB', 'U', 'F'], true)) {
                $failCount++;
            }
        }
        if ($failCount > 0 && $failCount === count($subjects)) {
            $overallOutcome = 'FAIL';
        }

        return [
            'result_status'             => self::STATUS_AVAILABLE,
            'overall_outcome'           => $overallOutcome,
            'register_number'           => strtoupper((string)($meta['register_number'] ?: $registerNumber)),
            'student_name'              => $meta['student_name'] ?: null,
            'faculty'                   => $faculty,
            'degree_programme'          => $meta['degree_programme'] ?: null,
            'department'                => $meta['department'] ?: null,
            'semester'                  => $meta['semester'] ?: null,
            'exam_session'              => $meta['exam_session'] ?: null,
            'total_marks'               => $totalMarks,
            'maximum_marks'             => $meta['maximum_marks'] ?? null,
            'overall_grade'             => $meta['overall_grade'] ?? null,
            'cgpa'                      => $meta['cgpa'] ?? null,
            'gpa'                       => $meta['gpa'] ?? null,
            'arrear_count'              => $arrearCount,
            'fee_status'                => $feeInfo['fee_status'] ?? self::FEE_STATUS_NONE,
            'examination_fee'           => $feeInfo['examination_fee'] ?? null,
            'tuition_fee'               => $feeInfo['tuition_fee'] ?? null,
            'hostel_fee'                => $feeInfo['hostel_fee'] ?? null,
            'other_fee'                 => $feeInfo['other_fee'] ?? null,
            'total_fee_due'             => $feeInfo['total_fee_due'] ?? null,
            'previous_semester_details' => $meta['previous_semester_details'] ?? null,
            'status_message'            => 'Result retrieved successfully.',
            'source_reference'          => $sourceRef,
            'subjects'                  => $subjects,
        ];
    }

    private function buildStatusResult(
        string $status,
        string $registerNumber,
        string $faculty,
        string $message,
        string $sourceRef,
        array $meta = [],
        array $feeInfo = []
    ): array {
        $defaultFeeStatus = ($status === self::STATUS_FEE_BLOCKED)
            ? self::FEE_STATUS_DUE
            : self::FEE_STATUS_UNAVAILABLE;

        return [
            'result_status'             => $status,
            'overall_outcome'           => 'NA',
            'register_number'           => strtoupper((string)(($meta['register_number'] ?? '') ?: $registerNumber)),
            'student_name'              => $meta['student_name'] ?? null,
            'faculty'                   => $faculty,
            'degree_programme'          => $meta['degree_programme'] ?? null,
            'department'                => $meta['department'] ?? null,
            'semester'                  => $meta['semester'] ?? null,
            'exam_session'              => $meta['exam_session'] ?? null,
            'total_marks'               => null,
            'maximum_marks'             => null,
            'overall_grade'             => null,
            'cgpa'                      => null,
            'gpa'                       => null,
            'arrear_count'              => 0,
            'fee_status'                => $feeInfo['fee_status'] ?? $defaultFeeStatus,
            'examination_fee'           => $feeInfo['examination_fee'] ?? null,
            'tuition_fee'               => $feeInfo['tuition_fee'] ?? null,
            'hostel_fee'                => $feeInfo['hostel_fee'] ?? null,
            'other_fee'                 => $feeInfo['other_fee'] ?? null,
            'total_fee_due'             => $feeInfo['total_fee_due'] ?? null,
            'previous_semester_details' => null,
            'status_message'            => $message,
            'source_reference'          => $sourceRef,
            'subjects'                  => [],
        ];
    }

    /**
     * Extract official fee due categories and balances from portal HTML.
     *
     * @return array<string, mixed>
     */
    private function extractFeeDetailsFromDom(DOMXPath $xpath, string $plainText): array
    {
        $examFee = null;
        $tuitionFee = null;
        $hostelFee = null;
        $otherFee = null;
        $explicitTotal = null;
        $hasFeeSection = (bool)preg_match('/(you have following fee due|fee\s*due|examinations?\s*fee|tuition\s*fee|hostel\s*fee)/i', $plainText);

        $rows = $xpath->query('//table//tr');
        if ($rows) {
            foreach ($rows as $tr) {
                $cells = $xpath->query('./th|./td', $tr);
                if (!$cells || $cells->length !== 2) {
                    continue;
                }
                $label = rtrim(strtolower(trim($this->normalizeText($cells->item(0)->textContent))), ': ');
                $rawVal = trim($this->normalizeText($cells->item(1)->textContent));
                $cleanNum = preg_replace('/[^0-9.]/', '', $rawVal);
                $numVal = ($cleanNum !== '' && is_numeric($cleanNum)) ? (float)$cleanNum : null;

                if (preg_match('/^examinations?\s*fee$/i', $label)) {
                    $examFee = $numVal;
                    $hasFeeSection = true;
                } elseif (preg_match('/^tuition\s*fee$/i', $label)) {
                    $tuitionFee = $numVal;
                    $hasFeeSection = true;
                } elseif (preg_match('/^hostel\s*fee$/i', $label)) {
                    $hostelFee = $numVal;
                    $hasFeeSection = true;
                } elseif (preg_match('/^total\s*(outstanding|fee|due).*$/i', $label)) {
                    $explicitTotal = $numVal;
                    $hasFeeSection = true;
                } elseif (preg_match('/\bfee\b/i', $label) && $numVal !== null) {
                    $otherFee = ($otherFee ?? 0.0) + $numVal;
                    $hasFeeSection = true;
                }
            }
        }

        $totalDue = $explicitTotal;
        if ($totalDue === null && ($examFee !== null || $tuitionFee !== null || $hostelFee !== null || $otherFee !== null)) {
            $totalDue = (float)($examFee ?? 0) + (float)($tuitionFee ?? 0) + (float)($hostelFee ?? 0) + (float)($otherFee ?? 0);
        }

        $feeStatus = null;
        if (preg_match('/you\s*have\s*following\s*fee\s*due/i', $plainText)) {
            $feeStatus = self::FEE_STATUS_DUE;
        } elseif (preg_match('/fee\s*partially\s*paid|partially\s*paid/i', $plainText)) {
            $feeStatus = self::FEE_STATUS_PARTIAL;
        } elseif (preg_match('/fee\s*payment\s*pending/i', $plainText)) {
            $feeStatus = self::FEE_STATUS_PENDING;
        } elseif ($totalDue !== null && $totalDue > 0) {
            $feeStatus = self::FEE_STATUS_DUE;
        } elseif (preg_match('/no\s*fee\s*due|fee\s*due\s*:\s*nil/i', $plainText)) {
            $feeStatus = self::FEE_STATUS_NONE;
        } elseif ($hasFeeSection) {
            $feeStatus = self::FEE_STATUS_DUE;
        }

        return [
            'fee_status'      => $feeStatus,
            'examination_fee' => $examFee,
            'tuition_fee'     => $tuitionFee,
            'hostel_fee'      => $hostelFee,
            'other_fee'       => $otherFee,
            'total_fee_due'   => $totalDue,
        ];
    }

    private function loadDom(string $html): ?DOMDocument
    {
        $dom = new DOMDocument();
        libxml_use_internal_errors(true);
        $loaded = @$dom->loadHTML('<?xml encoding="utf-8" ?>' . $html, LIBXML_NOWARNING | LIBXML_NOERROR);
        libxml_clear_errors();
        return $loaded ? $dom : null;
    }

    private function extractMetadataFromDom(DOMXPath $xpath, string $registerNumber, string $faculty): array
    {
        $text = $this->normalizeText($xpath->document->textContent ?? '');

        $meta = [
            'register_number'           => $registerNumber,
            'student_name'              => $this->matchLabel($text, ['Student Name', 'Name of the Candidate', 'Candidate Name', 'Name']),
            'degree_programme'          => $this->matchLabel($text, ['Degree', 'Programme', 'Program', 'Course']),
            'department'                => $this->matchLabel($text, ['Department', 'Branch', 'Specialization', 'Discipline']),
            'semester'                  => $this->matchLabel($text, ['Semester', 'Sem', 'Year/Sem']),
            'exam_session'              => $this->matchLabel($text, ['Examination', 'Exam Session', 'Month & Year', 'Session']),
            'total_marks'               => null,
            'maximum_marks'             => null,
            'overall_grade'             => $this->matchLabel($text, ['Overall Grade', 'Class']),
            'cgpa'                      => null,
            'gpa'                       => null,
            'previous_semester_details' => null,
        ];

        // Also check key-value table cells (<td>Label</td><td>Value</td>)
        $rows = $xpath->query('//table//tr');
        if ($rows) {
            foreach ($rows as $tr) {
                $cells = $xpath->query('./th|./td', $tr);
                if (!$cells || $cells->length < 2 || $cells->length > 4) {
                    continue;
                }
                for ($i = 0; $i < $cells->length - 1; $i += 2) {
                    $label = rtrim(strtolower(trim($this->normalizeText($cells->item($i)->textContent))), ': ');
                    $val   = trim($this->normalizeText($cells->item($i + 1)->textContent));
                    if ($val === '' || $val === ':') {
                        continue;
                    }
                    $val = ltrim($val, ': ');
                    if (preg_match('/^(student\s*name|name\s*of\s*the\s*candidate|candidate\s*name|name)$/', $label)) {
                        $meta['student_name'] = $val;
                    } elseif (preg_match('/^(degree|programme|program|course)$/', $label)) {
                        $meta['degree_programme'] = $val;
                    } elseif (preg_match('/^(department|branch|discipline)$/', $label)) {
                        $meta['department'] = $val;
                    } elseif (preg_match('/^(semester|sem)$/', $label) && !preg_match('/^(course\s*code|subject\s*code)$/i', $val)) {
                        $meta['semester'] = $val;
                    } elseif (preg_match('/^(exam\s*session|examination|month\s*(&|and)\s*year|session)$/', $label)) {
                        $meta['exam_session'] = $val;
                    } elseif (preg_match('/^cgpa$/', $label) && is_numeric($val)) {
                        $meta['cgpa'] = (float)$val;
                    } elseif (preg_match('/^(gpa|sgpa)$/', $label) && is_numeric($val)) {
                        $meta['gpa'] = (float)$val;
                    } elseif (preg_match('/^total\s*marks$/', $label) && is_numeric($val)) {
                        $meta['total_marks'] = (float)$val;
                    } elseif (preg_match('/^(max|maximum)\s*marks$/', $label) && is_numeric($val)) {
                        $meta['maximum_marks'] = (float)$val;
                    }
                }
            }
        }

        if ($meta['cgpa'] === null && preg_match('/CGPA\s*[:\-]?\s*(\d+(?:\.\d+)?)/i', $text, $m)) {
            $meta['cgpa'] = (float)$m[1];
        }
        if ($meta['gpa'] === null && preg_match('/\bS?GPA\s*[:\-]?\s*(\d+(?:\.\d+)?)/i', $text, $m)) {
            $meta['gpa'] = (float)$m[1];
        }

        return $meta;
    }

    /**
     * Dynamically extract subject rows from any marksheet HTML table.
     */
    private function extractSubjectsFromTables(DOMXPath $xpath): array
    {
        $tables = $xpath->query('//table');
        if (!$tables) {
            return [];
        }

        $subjects = [];
        foreach ($tables as $table) {
            $rows = $xpath->query('.//tr', $table);
            if (!$rows || $rows->length < 2) {
                continue;
            }

            $headerMap = null;
            foreach ($rows as $row) {
                $cells = $xpath->query('./th|./td', $row);
                if (!$cells || $cells->length < 4) {
                    continue;
                }

                $values = [];
                foreach ($cells as $cell) {
                    $values[] = trim($this->normalizeText($cell->textContent));
                }

                if ($headerMap === null) {
                    $detected = $this->detectSubjectHeaderMap($values);
                    if ($detected !== null) {
                        $headerMap = $detected;
                    }
                    continue;
                }

                // Skip summary/footer rows
                $joined = strtolower(implode(' ', $values));
                if (preg_match('/\b(grand\s*total|total\s*marks|cgpa|gpa|sgpa)\b/i', $joined)) {
                    continue;
                }

                $semIdx    = $headerMap['semester'] ?? null;
                $codeIdx   = $headerMap['code'] ?? null;
                $nameIdx   = $headerMap['name'] ?? null;
                $chIdx     = $headerMap['credit_hours'] ?? null;
                $gpIdx     = $headerMap['grade_point'] ?? null;
                $crIdx     = $headerMap['credits'] ?? null;
                $intIdx    = $headerMap['internal'] ?? null;
                $extIdx    = $headerMap['external'] ?? null;
                $totIdx    = $headerMap['total'] ?? null;
                $gradeIdx  = $headerMap['grade'] ?? null;
                $statusIdx = $headerMap['status'] ?? null;
                $yearIdx   = $headerMap['year'] ?? null;

                $code = $codeIdx !== null ? ($values[$codeIdx] ?? '') : '';
                $name = $nameIdx !== null ? ($values[$nameIdx] ?? '') : '';

                if ($code === '' && $name === '') {
                    continue;
                }

                $gradeVal = ($gradeIdx !== null && ($values[$gradeIdx] ?? '') !== '') ? $values[$gradeIdx] : null;
                $totVal = ($totIdx !== null && is_numeric($values[$totIdx] ?? '')) ? (float)$values[$totIdx] : null;
                if ($totVal === null && $gradeVal !== null && is_numeric($gradeVal)) {
                    $totVal = (float)$gradeVal;
                }

                $subjects[] = [
                    'semester'       => ($semIdx !== null && ($values[$semIdx] ?? '') !== '') ? $values[$semIdx] : null,
                    'subject_code'   => $code ?: 'SUB',
                    'subject_name'   => $name ?: null,
                    'credit_hours'   => ($chIdx !== null && ($values[$chIdx] ?? '') !== '') ? $values[$chIdx] : null,
                    'grade_point'    => ($gpIdx !== null && ($values[$gpIdx] ?? '') !== '') ? $values[$gpIdx] : null,
                    'credits'        => ($crIdx !== null && ($values[$crIdx] ?? '') !== '') ? $values[$crIdx] : null,
                    'internal_marks' => ($intIdx !== null && is_numeric($values[$intIdx] ?? '')) ? (float)$values[$intIdx] : null,
                    'external_marks' => ($extIdx !== null && is_numeric($values[$extIdx] ?? '')) ? (float)$values[$extIdx] : null,
                    'total_marks'    => $totVal,
                    'grade'          => $gradeVal,
                    'subject_status' => $this->normalizeSubjectStatus($statusIdx !== null ? ($values[$statusIdx] ?? 'Unknown') : 'Unknown'),
                    'exam_year'      => ($yearIdx !== null && ($values[$yearIdx] ?? '') !== '') ? $values[$yearIdx] : null,
                ];
            }

            if (!empty($subjects)) {
                break;
            }
        }

        return $subjects;
    }

    private function detectSubjectHeaderMap(array $headers): ?array
    {
        $map = [];
        foreach ($headers as $idx => $raw) {
            $h = strtolower(trim($raw));
            if (preg_match('/^(semester|sem)$/', $h)) {
                $map['semester'] = $idx;
            } elseif (preg_match('/(sub.*code|course.*code|paper.*code|^code$)/', $h)) {
                $map['code'] = $idx;
            } elseif (preg_match('/(sub.*name|course.*name|subject|course.*title|paper.*title|title)/', $h)) {
                $map['name'] = $idx;
            } elseif (preg_match('/credit\s*hours?/', $h)) {
                $map['credit_hours'] = $idx;
            } elseif (preg_match('/grade\s*point/', $h)) {
                $map['grade_point'] = $idx;
            } elseif (preg_match('/^credits?$/', $h)) {
                $map['credits'] = $idx;
            } elseif (preg_match('/(internal|cia|int\.?|ca)/', $h)) {
                $map['internal'] = $idx;
            } elseif (preg_match('/(external|ese|ext\.?|univ)/', $h)) {
                $map['external'] = $idx;
            } elseif (preg_match('/^(total|total\s*marks|marks)$/', $h)) {
                $map['total'] = $idx;
            } elseif (preg_match('/(grade\s*\/\s*mark|^grade$)/', $h)) {
                $map['grade'] = $idx;
            } elseif (preg_match('/(result|status|pass|remark)/', $h)) {
                $map['status'] = $idx;
            } elseif (preg_match('/^(year|exam\s*year)$/', $h)) {
                $map['year'] = $idx;
            }
        }

        if (isset($map['code']) || isset($map['name'])) {
            if (isset($map['total']) || isset($map['status']) || isset($map['grade'])) {
                return $map;
            }
        }
        return null;
    }

    private function normalizeSubjectStatus(string $status): string
    {
        $s = strtoupper(trim($status));
        if ($s === '' || $s === '-') {
            return 'Unknown';
        }
        if (in_array($s, ['P', 'PASS', 'PASSED'], true)) {
            return 'Pass';
        }
        if (in_array($s, ['F', 'FAIL', 'FAILED', 'RA', 'ARREAR', 'U'], true)) {
            return 'Fail';
        }
        if (in_array($s, ['AB', 'ABSENT', 'AAA'], true)) {
            return 'Absent';
        }
        return ucfirst(strtolower($s));
    }

    private function matchLabel(string $text, array $labels): ?string
    {
        foreach ($labels as $label) {
            $pattern = '/' . preg_quote($label, '/') . '\s*[:\-]\s*([^\r\n|]{2,80})/i';
            if (preg_match($pattern, $text, $m)) {
                $val = trim($m[1]);
                if ($val !== '') {
                    return $val;
                }
            }
        }
        return null;
    }

    private function normalizeText(string $text): string
    {
        return trim((string)preg_replace('/[ \t]+/', ' ', str_replace(["\r\n", "\r"], "\n", $text)));
    }

    private function containsCaptchaOrBotBlock(string $plainText, string $rawBody): bool
    {
        return (bool)preg_match('/(g-recaptcha|hcaptcha|turnstile|verify you are human|enter captcha|security code)/i', $rawBody . ' ' . $plainText);
    }

    private function isFeeBlocked(string $text): bool
    {
        return (bool)preg_match('/(fee\s*(due|pending|not\s*paid|payment\s*pending|restriction|blocked)|tuition\s*fee\s*pending)/i', $text);
    }

    private function isWithheld(string $text): bool
    {
        return (bool)preg_match('/(result\s*(is\s*)?withheld|\bwithheld\b|\bWH\b)/i', $text);
    }

    private function isInvalidRegisterNumber(string $text): bool
    {
        return (bool)preg_match('/(invalid\s*register\s*(number|no)|register\s*number\s*(not\s*found|does\s*not\s*exist)|no\s*record\s*found|no\s*such\s*roll\s*number)/i', $text);
    }

    private function isNotPublished(string $text): bool
    {
        return (bool)preg_match('/(result\s*(is\s*)?not\s*(yet\s*)?published|results?\s*unavailable|not\s*declared)/i', $text);
    }
}
