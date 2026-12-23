<?php
/**
 * ResultFetcher
 * Coordinates rate-limited fetching, temporary error retries, and parsing for a single register number.
 */

declare(strict_types=1);

require_once __DIR__ . '/UniversityClient.php';
require_once __DIR__ . '/ResultParser.php';

class ResultFetcher
{
    private UniversityClient $client;
    private ResultParser $parser;
    private int $maxRetries;
    private int $rateLimitMs;

    public function __construct(
        ?UniversityClient $client = null,
        ?ResultParser $parser = null,
        ?int $maxRetries = null,
        ?int $rateLimitMs = null
    ) {
        $this->client = $client ?? new UniversityClient();
        $this->parser = $parser ?? new ResultParser();
        $this->maxRetries = $maxRetries ?? (int)(function_exists('getSetting') ? getSetting('max_retries', (string)DEFAULT_MAX_RETRIES) : DEFAULT_MAX_RETRIES);
        $this->rateLimitMs = $rateLimitMs ?? (int)(function_exists('getSetting') ? getSetting('rate_limit_ms', (string)DEFAULT_RATE_LIMIT_MS) : DEFAULT_RATE_LIMIT_MS);
    }

    /**
     * Fetch and parse a single student's result with retry for transient errors.
     *
     * @return array{parsed: array<string, mixed>, http_code: int, attempts: int, error: ?string}
     */
    public function fetchAndParse(string $faculty, string $registerNumber): array
    {
        $attempts = 0;
        $lastResp = null;

        while ($attempts <= $this->maxRetries) {
            $attempts++;
            $lastResp = $this->client->fetchResult($faculty, $registerNumber);

            if ($lastResp['ok']) {
                $parsed = $this->parser->parse(
                    $lastResp['body'],
                    $faculty,
                    $registerNumber,
                    $lastResp['source_ref']
                );
                return [
                    'parsed'    => $parsed,
                    'http_code' => $lastResp['http_code'],
                    'attempts'  => $attempts,
                    'error'     => null,
                ];
            }

            // Do not retry if restricted (403/429/CAPTCHA/manual mode) or non-retryable client error
            if ($lastResp['restricted'] || !$lastResp['retryable'] || $attempts > $this->maxRetries) {
                break;
            }

            // Exponential backoff before retry
            usleep($attempts * 500000);
        }

        $status = ($lastResp['restricted'] ?? false)
            ? ResultParser::STATUS_MANUAL_VERIFICATION
            : ResultParser::STATUS_TECHNICAL_ERROR;

        $errorMsg = $lastResp['error'] ?? 'University server unavailable.';

        return [
            'parsed' => [
                'result_status'             => $status,
                'overall_outcome'           => 'NA',
                'register_number'           => strtoupper($registerNumber),
                'student_name'              => null,
                'faculty'                   => $faculty,
                'degree_programme'          => null,
                'department'                => null,
                'semester'                  => null,
                'exam_session'              => null,
                'total_marks'               => null,
                'maximum_marks'             => null,
                'overall_grade'             => null,
                'cgpa'                      => null,
                'gpa'                       => null,
                'arrear_count'              => 0,
                'fee_status'                => ResultParser::FEE_STATUS_UNAVAILABLE,
                'examination_fee'           => null,
                'tuition_fee'               => null,
                'hostel_fee'                => null,
                'other_fee'                 => null,
                'total_fee_due'             => null,
                'previous_semester_details' => null,
                'status_message'            => $errorMsg,
                'source_reference'          => $lastResp['source_ref'] ?? OFFICIAL_RESULT_URL,
                'subjects'                  => [],
            ],
            'http_code' => (int)($lastResp['http_code'] ?? 0),
            'attempts'  => $attempts,
            'error'     => $errorMsg,
        ];
    }

    /**
     * Fetch and parse a batch of register numbers concurrently with bounded concurrency.
     *
     * @param string[] $registerNumbers
     * @return array<string, array{parsed: array<string, mixed>, http_code: int, attempts: int, error: ?string}>
     */
    public function fetchAndParseBatch(string $faculty, array $registerNumbers, int $concurrency = 5): array
    {
        $rawResponses = $this->client->fetchMulti($faculty, $registerNumbers, $concurrency);
        $outputs = [];
        $retryQueue = [];

        foreach ($rawResponses as $reg => $resp) {
            $regStr = (string)$reg;
            if ($resp['ok']) {
                $outputs[$regStr] = [
                    'parsed'    => $this->parser->parse($resp['body'], $faculty, $regStr, $resp['source_ref']),
                    'http_code' => $resp['http_code'],
                    'attempts'  => 1,
                    'error'     => null,
                ];
            } elseif (!$resp['restricted'] && $resp['retryable'] && $this->maxRetries > 0) {
                $retryQueue[] = $regStr;
            } else {
                $outputs[$regStr] = $this->buildErrorOutcome($faculty, $regStr, $resp, 1);
            }
        }

        if (!empty($retryQueue)) {
            usleep(250000);
            $retryResponses = $this->client->fetchMulti($faculty, $retryQueue, min(3, $concurrency));
            foreach ($retryResponses as $reg => $resp) {
                $regStr = (string)$reg;
                if ($resp['ok']) {
                    $outputs[$regStr] = [
                        'parsed'    => $this->parser->parse($resp['body'], $faculty, $regStr, $resp['source_ref']),
                        'http_code' => $resp['http_code'],
                        'attempts'  => 2,
                        'error'     => null,
                    ];
                } else {
                    $outputs[$regStr] = $this->buildErrorOutcome($faculty, $regStr, $resp, 2);
                }
            }
        }

        return $outputs;
    }

    private function buildErrorOutcome(string $faculty, string $registerNumber, array $resp, int $attempts): array
    {
        $status = ($resp['restricted'] ?? false)
            ? ResultParser::STATUS_MANUAL_VERIFICATION
            : ResultParser::STATUS_TECHNICAL_ERROR;
        $errorMsg = $resp['error'] ?? 'University server unavailable.';

        return [
            'parsed' => [
                'result_status'             => $status,
                'overall_outcome'           => 'NA',
                'register_number'           => strtoupper($registerNumber),
                'student_name'              => null,
                'faculty'                   => $faculty,
                'degree_programme'          => null,
                'department'                => null,
                'semester'                  => null,
                'exam_session'              => null,
                'total_marks'               => null,
                'maximum_marks'             => null,
                'overall_grade'             => null,
                'cgpa'                      => null,
                'gpa'                       => null,
                'arrear_count'              => 0,
                'fee_status'                => ResultParser::FEE_STATUS_UNAVAILABLE,
                'examination_fee'           => null,
                'tuition_fee'               => null,
                'hostel_fee'                => null,
                'other_fee'                 => null,
                'total_fee_due'             => null,
                'previous_semester_details' => null,
                'status_message'            => $errorMsg,
                'source_reference'          => $resp['source_ref'] ?? OFFICIAL_RESULT_URL,
                'subjects'                  => [],
            ],
            'http_code' => (int)($resp['http_code'] ?? 0),
            'attempts'  => $attempts,
            'error'     => $errorMsg,
        ];
    }

    public function sleepRateLimit(): void
    {
        if ($this->rateLimitMs > 0) {
            usleep($this->rateLimitMs * 1000);
        }
    }
}
