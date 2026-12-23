<?php
/**
 * BatchProcessor
 * Manages batch creation, queuing, chunked execution, pause/resume/cancel,
 * duplicate prevention, and transactional persistence of results and subjects.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/ResultValidator.php';
require_once __DIR__ . '/ResultFetcher.php';
require_once __DIR__ . '/ResultParser.php';

class BatchProcessor
{
    private PDO $pdo;
    private ResultFetcher $fetcher;

    public function __construct(?PDO $pdo = null, ?ResultFetcher $fetcher = null)
    {
        $this->pdo = $pdo ?? getDB();
        $this->fetcher = $fetcher ?? new ResultFetcher();
    }

    /**
     * Create a new batch and queue a fetch job.
     *
     * @param string[] $registerNumbers
     * @return array{batch_id: int, job_id: int, queued_count: int, skipped_existing: int}
     */
    public function createBatchAndQueue(
        string $batchName,
        string $faculty,
        array $registerNumbers,
        ?string $department = null,
        ?string $semester = null,
        ?string $examSession = null,
        ?int $userId = null,
        int $rateLimitMs = 1000
    ): array {
        if (!ResultValidator::validateFaculty($faculty)) {
            throw new InvalidArgumentException('Unsupported Faculty selected.');
        }

        $cleanRegs = [];
        foreach ($registerNumbers as $reg) {
            $r = strtoupper(trim((string)$reg));
            if (ResultValidator::validateRegisterNumber($r)) {
                $cleanRegs[$r] = $r;
            }
        }
        $cleanRegs = array_values($cleanRegs);

        if (empty($cleanRegs)) {
            throw new InvalidArgumentException('No valid Register Numbers provided.');
        }

        $finalName = trim($batchName) ?: ($faculty . ' Batch ' . date('Y-m-d H:i:s'));
        $dupStmt = $this->pdo->prepare('SELECT id FROM batches WHERE LOWER(batch_name) = LOWER(?) LIMIT 1');
        $dupStmt->execute([$finalName]);
        if ($dupStmt->fetchColumn()) {
            throw new InvalidArgumentException("Batch name '$finalName' already exists. Please choose a unique Batch Name.");
        }

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO batches (batch_name, faculty, department, semester, exam_session, created_by)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $finalName,
                $faculty,
                $department ?: null,
                $semester ?: null,
                $examSession ?: null,
                $userId,
            ]);
            $batchId = (int)$this->pdo->lastInsertId();

            $jobStmt = $this->pdo->prepare(
                'INSERT INTO fetch_jobs (batch_id, total_requests, completed_requests, successful_requests, restricted_requests, failed_requests, job_status, rate_limit_ms, register_queue_json, started_at)
                 VALUES (?, ?, 0, 0, 0, 0, "queued", ?, ?, NOW())'
            );
            $jobStmt->execute([
                $batchId,
                count($cleanRegs),
                max(200, $rateLimitMs),
                json_encode($cleanRegs),
            ]);
            $jobId = (int)$this->pdo->lastInsertId();

            $this->pdo->commit();
            return [
                'batch_id'         => $batchId,
                'job_id'           => $jobId,
                'queued_count'     => count($cleanRegs),
                'skipped_existing' => 0,
            ];
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Queue a recheck job for an existing batch (only eligible non-available records unless $includeAvailable is true).
     */
    public function queueRecheckJob(int $batchId, bool $includeAvailable = false): array
    {
        $batch = $this->getBatch($batchId);
        if (!$batch) {
            throw new RuntimeException('Batch not found.');
        }

        $sql = 'SELECT s.register_number, r.result_status
                FROM results r
                JOIN students s ON s.id = r.student_id
                WHERE r.batch_id = ?';
        if (!$includeAvailable) {
            $sql .= ' AND r.result_status <> "RESULT AVAILABLE"';
        }
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$batchId]);
        $rows = $stmt->fetchAll();

        $regs = array_column($rows, 'register_number');
        if (empty($regs)) {
            throw new RuntimeException('No eligible records need rechecking in this batch.');
        }

        // Supersede any older open jobs for this batch so pending counts stay accurate
        $this->pdo->prepare(
            'UPDATE fetch_jobs SET job_status = "cancelled", completed_at = NOW() WHERE batch_id = ? AND job_status IN ("queued", "running", "paused")'
        )->execute([$batchId]);

        $rateLimitMs = (int)getSetting('rate_limit_ms', (string)DEFAULT_RATE_LIMIT_MS);
        $jobStmt = $this->pdo->prepare(
            'INSERT INTO fetch_jobs (batch_id, total_requests, completed_requests, successful_requests, restricted_requests, failed_requests, job_status, rate_limit_ms, register_queue_json, started_at)
             VALUES (?, ?, 0, 0, 0, 0, "queued", ?, ?, NOW())'
        );
        $jobStmt->execute([$batchId, count($regs), max(200, $rateLimitMs), json_encode(array_values($regs))]);

        return [
            'batch_id'     => $batchId,
            'job_id'       => (int)$this->pdo->lastInsertId(),
            'queued_count' => count($regs),
        ];
    }

    /**
     * Process the next chunk of queued register numbers for a job.
     */
    public function processNextChunk(int $jobId, int $chunkSize = 5): array
    {
        $job = $this->getJob($jobId);
        if (!$job) {
            throw new RuntimeException('Fetch job not found.');
        }

        if (in_array($job['job_status'], ['paused', 'cancelled', 'completed'], true)) {
            return $this->formatJobStatus($job);
        }

        $batch = $this->getBatch((int)$job['batch_id']);
        if (!$batch) {
            throw new RuntimeException('Associated batch not found.');
        }

        if ($job['job_status'] === 'queued') {
            $this->pdo->prepare('UPDATE fetch_jobs SET job_status = "running" WHERE id = ?')->execute([$jobId]);
        }

        $queue = json_decode((string)$job['register_queue_json'], true) ?: [];
        $offset = (int)$job['completed_requests'];
        $slice = array_slice($queue, $offset, max(1, $chunkSize));

        if (empty($slice)) {
            $this->pdo->prepare('UPDATE fetch_jobs SET job_status = "completed", completed_at = NOW() WHERE id = ?')
                ->execute([$jobId]);
            return $this->formatJobStatus($this->getJob($jobId));
        }

        $completedDelta = 0;
        $successDelta = 0;
        $restrictedDelta = 0;
        $failedDelta = 0;
        $toFetch = [];

        foreach ($slice as $regNo) {
            if ($this->hasAvailableResult((int)$batch['id'], $regNo)) {
                $completedDelta++;
                $successDelta++;
                $this->logFetch((int)$batch['id'], $regNo, 'SKIPPED_EXISTING', 'Already retrieved in this batch.', 200, 0);
            } else {
                $toFetch[] = $regNo;
            }
        }

        if (!empty($toFetch)) {
            $outcomes = $this->fetcher->fetchAndParseBatch($batch['faculty'], $toFetch, 2);
            $this->ensureDbConnection();
            foreach ($outcomes as $regNo => $outcome) {
                $regStr = (string)$regNo;
                $parsed = $outcome['parsed'];
                $this->saveStudentResult((int)$batch['id'], $batch, $parsed);
                $this->logFetch(
                    (int)$batch['id'],
                    $regStr,
                    $parsed['result_status'],
                    $outcome['error'] ?? $parsed['status_message'],
                    $outcome['http_code'],
                    $outcome['attempts']
                );

                $isSuccess = $parsed['result_status'] === ResultParser::STATUS_AVAILABLE;
                $isRestricted = in_array($parsed['result_status'], [
                    ResultParser::STATUS_FEE_BLOCKED,
                    ResultParser::STATUS_WITHHELD,
                    ResultParser::STATUS_NOT_PUBLISHED,
                ], true);

                $completedDelta++;
                if ($isSuccess) {
                    $successDelta++;
                } elseif ($isRestricted) {
                    $restrictedDelta++;
                } else {
                    $failedDelta++;
                }
            }
        }

        $this->pdo->prepare(
            'UPDATE fetch_jobs
             SET completed_requests = completed_requests + ?,
                 successful_requests = successful_requests + ?,
                 restricted_requests = restricted_requests + ?,
                 failed_requests = failed_requests + ?
             WHERE id = ?'
        )->execute([$completedDelta, $successDelta, $restrictedDelta, $failedDelta, $jobId]);

        $updated = $this->getJob($jobId);
        if ($updated && (int)$updated['completed_requests'] >= (int)$updated['total_requests']) {
            $this->pdo->prepare('UPDATE fetch_jobs SET job_status = "completed", completed_at = NOW() WHERE id = ?')
                ->execute([$jobId]);
            $updated = $this->getJob($jobId);
        }

        return $this->formatJobStatus($updated);
    }

    /**
     * Save or update a student, their result, and their dynamic subjects inside a transaction.
     */
    public function saveStudentResult(int $batchId, array $batch, array $parsed): int
    {
        $this->pdo->beginTransaction();
        try {
            $regNo = strtoupper(trim((string)$parsed['register_number']));
            $faculty = $parsed['faculty'] ?: $batch['faculty'];

            // Upsert student
            $stuStmt = $this->pdo->prepare(
                'SELECT id FROM students WHERE register_number = ? AND faculty = ? LIMIT 1'
            );
            $stuStmt->execute([$regNo, $faculty]);
            $studentId = $stuStmt->fetchColumn();

            if ($studentId) {
                $this->pdo->prepare(
                    'UPDATE students
                     SET student_name = COALESCE(?, student_name),
                         degree_programme = COALESCE(?, degree_programme),
                         department = COALESCE(?, department)
                     WHERE id = ?'
                )->execute([
                    $parsed['student_name'],
                    $parsed['degree_programme'],
                    $parsed['department'] ?: ($batch['department'] ?? null),
                    (int)$studentId,
                ]);
                $studentId = (int)$studentId;
            } else {
                $this->pdo->prepare(
                    'INSERT INTO students (register_number, student_name, faculty, degree_programme, department)
                     VALUES (?, ?, ?, ?, ?)'
                )->execute([
                    $regNo,
                    $parsed['student_name'],
                    $faculty,
                    $parsed['degree_programme'],
                    $parsed['department'] ?: ($batch['department'] ?? null),
                ]);
                $studentId = (int)$this->pdo->lastInsertId();
            }

            // Upsert result for (student_id, batch_id)
            $resCheck = $this->pdo->prepare('SELECT id FROM results WHERE student_id = ? AND batch_id = ? LIMIT 1');
            $resCheck->execute([$studentId, $batchId]);
            $existingResultId = $resCheck->fetchColumn();

            if ($existingResultId) {
                $resultId = (int)$existingResultId;
                $this->pdo->prepare(
                    'UPDATE results
                     SET total_marks = ?, maximum_marks = ?, result_status = ?, overall_outcome = ?,
                         overall_grade = ?, cgpa = ?, gpa = ?, arrear_count = ?,
                         fee_status = ?, examination_fee = ?, tuition_fee = ?, hostel_fee = ?,
                         other_fee = ?, total_fee_due = ?, fee_last_checked_at = NOW(),
                         semester = ?, exam_session = ?, previous_semester_details = ?,
                         status_message = ?, source_reference = ?, retrieved_at = NOW()
                     WHERE id = ?'
                )->execute([
                    $parsed['total_marks'],
                    $parsed['maximum_marks'],
                    $parsed['result_status'],
                    $parsed['overall_outcome'] ?? 'NA',
                    $parsed['overall_grade'],
                    $parsed['cgpa'],
                    $parsed['gpa'],
                    (int)($parsed['arrear_count'] ?? 0),
                    $parsed['fee_status'] ?? ResultParser::FEE_STATUS_UNAVAILABLE,
                    $parsed['examination_fee'] ?? null,
                    $parsed['tuition_fee'] ?? null,
                    $parsed['hostel_fee'] ?? null,
                    $parsed['other_fee'] ?? null,
                    $parsed['total_fee_due'] ?? null,
                    $parsed['semester'] ?: ($batch['semester'] ?? null),
                    $parsed['exam_session'] ?: ($batch['exam_session'] ?? null),
                    $parsed['previous_semester_details'],
                    $parsed['status_message'],
                    $parsed['source_reference'],
                    $resultId,
                ]);
                $this->pdo->prepare('DELETE FROM subjects WHERE result_id = ?')->execute([$resultId]);
            } else {
                $this->pdo->prepare(
                    'INSERT INTO results (
                        student_id, batch_id, total_marks, maximum_marks, result_status, overall_outcome,
                        overall_grade, cgpa, gpa, arrear_count,
                        fee_status, examination_fee, tuition_fee, hostel_fee, other_fee, total_fee_due, fee_last_checked_at,
                        semester, exam_session, previous_semester_details, status_message, source_reference, retrieved_at
                     ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?, ?, ?, ?, ?, NOW())'
                )->execute([
                    $studentId,
                    $batchId,
                    $parsed['total_marks'],
                    $parsed['maximum_marks'],
                    $parsed['result_status'],
                    $parsed['overall_outcome'] ?? 'NA',
                    $parsed['overall_grade'],
                    $parsed['cgpa'],
                    $parsed['gpa'],
                    (int)($parsed['arrear_count'] ?? 0),
                    $parsed['fee_status'] ?? ResultParser::FEE_STATUS_UNAVAILABLE,
                    $parsed['examination_fee'] ?? null,
                    $parsed['tuition_fee'] ?? null,
                    $parsed['hostel_fee'] ?? null,
                    $parsed['other_fee'] ?? null,
                    $parsed['total_fee_due'] ?? null,
                    $parsed['semester'] ?: ($batch['semester'] ?? null),
                    $parsed['exam_session'] ?: ($batch['exam_session'] ?? null),
                    $parsed['previous_semester_details'],
                    $parsed['status_message'],
                    $parsed['source_reference'],
                ]);
                $resultId = (int)$this->pdo->lastInsertId();
            }

            if (!empty($parsed['subjects'])) {
                $subStmt = $this->pdo->prepare(
                    'INSERT INTO subjects (result_id, semester, subject_code, subject_name, credit_hours, grade_point, credits, internal_marks, external_marks, total_marks, grade, subject_status, exam_year)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                );
                foreach ($parsed['subjects'] as $sub) {
                    $subStmt->execute([
                        $resultId,
                        $sub['semester'] ?? null,
                        $sub['subject_code'],
                        $sub['subject_name'],
                        $sub['credit_hours'] ?? null,
                        $sub['grade_point'] ?? null,
                        $sub['credits'] ?? null,
                        $sub['internal_marks'],
                        $sub['external_marks'],
                        $sub['total_marks'],
                        $sub['grade'],
                        $sub['subject_status'],
                        $sub['exam_year'] ?? null,
                    ]);
                }
            }

            $this->pdo->commit();
            return $resultId;
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    public function updateJobStatus(int $jobId, string $status): void
    {
        $allowed = ['running', 'paused', 'cancelled'];
        if (!in_array($status, $allowed, true)) {
            throw new InvalidArgumentException('Invalid job status.');
        }
        $sql = 'UPDATE fetch_jobs SET job_status = ?' . ($status === 'cancelled' ? ', completed_at = NOW()' : '') . ' WHERE id = ?';
        $this->pdo->prepare($sql)->execute([$status, $jobId]);
    }

    public function getJob(int $jobId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM fetch_jobs WHERE id = ? LIMIT 1');
        $stmt->execute([$jobId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function getBatch(int $batchId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM batches WHERE id = ? LIMIT 1');
        $stmt->execute([$batchId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function formatJobStatus(?array $job): array
    {
        if (!$job) {
            return ['error' => 'Job not found'];
        }
        $total = (int)$job['total_requests'];
        $completed = (int)$job['completed_requests'];
        return [
            'job_id'              => (int)$job['id'],
            'batch_id'            => (int)$job['batch_id'],
            'job_status'          => $job['job_status'],
            'total_requests'      => $total,
            'completed_requests'  => $completed,
            'remaining_requests'  => max(0, $total - $completed),
            'successful_requests' => (int)$job['successful_requests'],
            'restricted_requests' => (int)$job['restricted_requests'],
            'failed_requests'     => (int)$job['failed_requests'],
            'percent'             => $total > 0 ? round(($completed / $total) * 100, 1) : 100,
            'started_at'          => $job['started_at'],
            'completed_at'        => $job['completed_at'],
        ];
    }

    private function hasAvailableResult(int $batchId, string $regNo): bool
    {
        $stmt = $this->pdo->prepare(
            'SELECT r.id
             FROM results r
             JOIN students s ON s.id = r.student_id
             WHERE r.batch_id = ? AND s.register_number = ? AND r.result_status = "RESULT AVAILABLE"
             LIMIT 1'
        );
        $stmt->execute([$batchId, strtoupper($regNo)]);
        return (bool)$stmt->fetchColumn();
    }

    private function ensureDbConnection(): void
    {
        try {
            $this->pdo->query('SELECT 1');
        } catch (Throwable $e) {
            if (function_exists('getDB')) {
                $this->pdo = getDB(true);
            }
        }
    }

    private function logFetch(int $batchId, string $regNo, string $status, ?string $error, int $httpCode, int $attempts): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO fetch_logs (batch_id, register_number, response_status, error_message, http_code, attempts)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([$batchId, strtoupper($regNo), $status, $error, $httpCode ?: null, $attempts]);
    }
}
