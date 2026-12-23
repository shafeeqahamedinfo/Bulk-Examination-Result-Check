<?php
/**
 * UniversityClient
 * Official Annamalai University Examination Result Portal Adapter.
 * Uses PHP cURL where permitted, respects rate limits, and never bypasses CAPTCHA or anti-bot controls.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/auth.php';

class UniversityClient
{
    private string $portalUrl;
    private int $timeoutSec;
    private string $integrationMode;

    public function __construct(?string $portalUrl = null, ?int $timeoutSec = null, ?string $integrationMode = null)
    {
        $this->portalUrl = $portalUrl ?: (function_exists('getSetting') ? getSetting('official_portal_url', OFFICIAL_RESULT_URL) : OFFICIAL_RESULT_URL);
        $this->timeoutSec = $timeoutSec ?: (int)(function_exists('getSetting') ? getSetting('request_timeout_sec', (string)OFFICIAL_PORTAL_TIMEOUT) : OFFICIAL_PORTAL_TIMEOUT);
        $this->integrationMode = $integrationMode ?: (function_exists('getSetting') ? getSetting('integration_mode', 'official_portal') : 'official_portal');
    }

    /**
     * Inspect the official result portal page to identify form action, method, and field names.
     *
     * @return array<string, mixed>
     */
    public function inspectPortalForm(): array
    {
        if (!function_exists('curl_init')) {
            return [
                'ok'    => false,
                'error' => 'PHP cURL extension is not enabled.',
            ];
        }

        $resp = $this->httpGet($this->portalUrl);
        if (!$resp['ok']) {
            return $resp;
        }

        $html = $resp['body'];
        $dom = new DOMDocument();
        libxml_use_internal_errors(true);
        @$dom->loadHTML($html);
        libxml_clear_errors();

        $xpath = new DOMXPath($dom);
        $forms = $xpath->query('//form');
        $formInfo = [];

        if ($forms) {
            foreach ($forms as $form) {
                $fields = [];
                $inputs = $xpath->query('.//input|.//select', $form);
                if ($inputs) {
                    foreach ($inputs as $el) {
                        $name = $el->getAttribute('name');
                        if ($name !== '') {
                            $fields[] = [
                                'tag'  => $el->nodeName,
                                'name' => $name,
                                'type' => $el->getAttribute('type') ?: $el->nodeName,
                            ];
                        }
                    }
                }
                $formInfo[] = [
                    'action' => $form->getAttribute('action'),
                    'method' => strtoupper($form->getAttribute('method') ?: 'POST'),
                    'fields' => $fields,
                ];
            }
        }

        $hasCaptcha = (bool)preg_match('/(g-recaptcha|hcaptcha|turnstile|captcha)/i', $html);

        return [
            'ok'          => true,
            'http_code'   => $resp['http_code'],
            'portal_url'  => $this->portalUrl,
            'has_captcha' => $hasCaptcha,
            'forms'       => $formInfo,
        ];
    }

    /**
     * Fetch a student's raw result response from the official portal (or configured adapter).
     *
     * @return array{ok: bool, http_code: int, body: string, error: ?string, retryable: bool, restricted: bool, source_ref: string}
     */
    public function fetchResult(string $faculty, string $registerNumber): array
    {
        if ($this->integrationMode === 'manual_upload') {
            return [
                'ok'         => false,
                'http_code'  => 0,
                'body'       => '',
                'error'      => 'System is configured in Manual Result Upload mode. Upload official result documents instead of automated fetching.',
                'retryable'  => false,
                'restricted' => true,
                'source_ref' => 'manual_upload',
            ];
        }

        if (!function_exists('curl_init') || !function_exists('curl_exec')) {
            return $this->streamPost($this->portalUrl, $postFields);
        }

        $facultyCode = FACULTY_PORTAL_CODES[$faculty] ?? strtoupper($faculty);
        $cleanReg = strtoupper(trim($registerNumber));

        // Match exact form fields of the configured Annamalai University portal
        if (stripos($this->portalUrl, 'rs_view_cdoe.php') !== false) {
            $postFields = [
                'txtreg'           => $cleanReg,
                'button_regsubmit' => '             Submit             ',
            ];
        } else {
            // On-Campus portal (rs_view.php)
            $postFields = [
                'txtreg'           => $cleanReg,
                'lstfact'          => $facultyCode,
                'button_regsubmit' => '             Submit             ',
            ];
        }

        return $this->httpPost($this->portalUrl, $postFields);
    }

    /**
     * Fetch multiple register numbers concurrently using curl_multi (bounded concurrency for speed + politeness).
     *
     * @param string[] $registerNumbers
     * @return array<string, array{ok: bool, http_code: int, body: string, error: ?string, retryable: bool, restricted: bool, source_ref: string}>
     */
    public function fetchMulti(string $faculty, array $registerNumbers, int $concurrency = 5): array
    {
        $results = [];
        if (empty($registerNumbers)) {
            return $results;
        }

        if (
            $this->integrationMode === 'manual_upload'
            || !function_exists('curl_multi_init')
            || !function_exists('curl_multi_exec')
            || !function_exists('curl_multi_add_handle')
            || !function_exists('curl_multi_getcontent')
            || !function_exists('curl_multi_remove_handle')
            || !function_exists('curl_multi_close')
        ) {
            foreach ($registerNumbers as $reg) {
                $regStr = (string)$reg;
                $results[$regStr] = $this->fetchResult($faculty, $regStr);
            }
            return $results;
        }

        $facultyCode = FACULTY_PORTAL_CODES[$faculty] ?? strtoupper($faculty);
        $isCdoe = stripos($this->portalUrl, 'rs_view_cdoe.php') !== false;
        $chunks = array_chunk($registerNumbers, max(1, min(10, $concurrency)));

        foreach ($chunks as $wave) {
            $mh = curl_multi_init();
            $handles = [];

            foreach ($wave as $reg) {
                $cleanReg = strtoupper(trim($reg));
                $postFields = $isCdoe
                    ? ['txtreg' => $cleanReg, 'button_regsubmit' => '             Submit             ']
                    : ['txtreg' => $cleanReg, 'lstfact' => $facultyCode, 'button_regsubmit' => '             Submit             '];

                $ch = curl_init($this->portalUrl);
                curl_setopt_array($ch, [
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_FOLLOWLOCATION => true,
                    CURLOPT_MAXREDIRS      => 3,
                    CURLOPT_POST           => true,
                    CURLOPT_POSTFIELDS     => http_build_query($postFields),
                    CURLOPT_TIMEOUT        => $this->timeoutSec,
                    CURLOPT_CONNECTTIMEOUT => 12,
                    CURLOPT_SSL_VERIFYPEER => true,
                    CURLOPT_HTTP_VERSION   => CURL_HTTP_VERSION_1_1,
                    CURLOPT_ENCODING       => '',
                    CURLOPT_USERAGENT      => 'AUResultHub/1.0 (+Academic-Result-Analytics)',
                    CURLOPT_HTTPHEADER     => [
                        'Content-Type: application/x-www-form-urlencoded',
                        'Accept: text/html,application/xhtml+xml,application/json;q=0.9,*/*;q=0.8',
                    ],
                ]);
                curl_multi_add_handle($mh, $ch);
                $handles[$reg] = $ch;
            }

            $running = null;
            do {
                $status = curl_multi_exec($mh, $running);
                if ($running) {
                    curl_multi_select($mh, 0.2);
                }
            } while ($running > 0 && $status === CURLM_OK);

            $multiErrors = [];
            while ($info = curl_multi_info_read($mh)) {
                if ($info['msg'] === CURLMSG_DONE && $info['result'] !== CURLE_OK) {
                    $multiErrors[(int)$info['handle']] = $info['result'];
                }
            }

            foreach ($handles as $reg => $ch) {
                $regStr = (string)$reg;
                $body   = curl_multi_getcontent($ch);
                $err    = curl_error($ch);
                $errno  = $multiErrors[(int)$ch] ?? curl_errno($ch);
                $code   = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_multi_remove_handle($mh, $ch);
                curl_close($ch);

                if ($body === null || $body === false || $errno !== 0 || $code === 0) {
                    $isTimeout = ($errno === CURLE_OPERATION_TIMEDOUT || $errno === CURLE_COULDNT_CONNECT);
                    $results[$regStr] = [
                        'ok'         => false,
                        'http_code'  => $code,
                        'body'       => '',
                        'error'      => $err !== '' ? ($isTimeout ? 'University server timeout (' . $err . ').' : 'Network error: ' . $err) : 'Connection dropped by university server.',
                        'retryable'  => true,
                        'restricted' => false,
                        'source_ref' => $this->portalUrl,
                    ];
                } elseif ($code === 403 || $code === 429) {
                    $results[$regStr] = [
                        'ok'         => false,
                        'http_code'  => $code,
                        'body'       => (string)$body,
                        'error'      => "Official portal restricted automated request (HTTP $code).",
                        'retryable'  => false,
                        'restricted' => true,
                        'source_ref' => $this->portalUrl,
                    ];
                } elseif ($code >= 500) {
                    $results[$regStr] = [
                        'ok'         => false,
                        'http_code'  => $code,
                        'body'       => (string)$body,
                        'error'      => "University server error (HTTP $code).",
                        'retryable'  => true,
                        'restricted' => false,
                        'source_ref' => $this->portalUrl,
                    ];
                } else {
                    $results[$regStr] = [
                        'ok'         => $code >= 200 && $code < 400,
                        'http_code'  => $code,
                        'body'       => (string)$body,
                        'error'      => $code >= 400 ? "Unexpected HTTP status $code." : null,
                        'retryable'  => false,
                        'restricted' => false,
                        'source_ref' => $this->portalUrl,
                    ];
                }
            }
            curl_multi_close($mh);
        }

        return $results;
    }

    private function httpGet(string $url): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 3,
            CURLOPT_TIMEOUT        => $this->timeoutSec,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_USERAGENT      => 'AUResultHub/1.0 (+Academic-Result-Analytics)',
        ]);

        $body = curl_exec($ch);
        $err  = curl_error($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($body === false) {
            return [
                'ok'         => false,
                'http_code'  => $code,
                'body'       => '',
                'error'      => 'Connection error: ' . $err,
                'retryable'  => true,
                'restricted' => false,
                'source_ref' => $url,
            ];
        }

        return [
            'ok'         => $code >= 200 && $code < 400,
            'http_code'  => $code,
            'body'       => (string)$body,
            'error'      => $code >= 400 ? "HTTP $code returned by official portal." : null,
            'retryable'  => $code >= 500 || $code === 429,
            'restricted' => $code === 403 || $code === 429,
            'source_ref' => $url,
        ];
    }

    private function httpPost(string $url, array $fields): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 3,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => http_build_query($fields),
            CURLOPT_TIMEOUT        => $this->timeoutSec,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_USERAGENT      => 'AUResultHub/1.0 (+Academic-Result-Analytics)',
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/x-www-form-urlencoded',
                'Accept: text/html,application/xhtml+xml,application/json;q=0.9,*/*;q=0.8',
            ],
        ]);

        $body = curl_exec($ch);
        $err  = curl_error($ch);
        $errno = curl_errno($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($body === false) {
            $isTimeout = ($errno === CURLE_OPERATION_TIMEDOUT || $errno === CURLE_COULDNT_CONNECT);
            return [
                'ok'         => false,
                'http_code'  => $code,
                'body'       => '',
                'error'      => $isTimeout ? 'University server timeout or unavailable (' . $err . ').' : 'Network error: ' . $err,
                'retryable'  => true,
                'restricted' => false,
                'source_ref' => $url,
            ];
        }

        if ($code === 403 || $code === 429) {
            return [
                'ok'         => false,
                'http_code'  => $code,
                'body'       => (string)$body,
                'error'      => "Official portal restricted automated request (HTTP $code). Use manual result upload if access is restricted.",
                'retryable'  => false,
                'restricted' => true,
                'source_ref' => $url,
            ];
        }

        if ($code >= 500) {
            return [
                'ok'         => false,
                'http_code'  => $code,
                'body'       => (string)$body,
                'error'      => "University server error (HTTP $code).",
                'retryable'  => true,
                'restricted' => false,
                'source_ref' => $url,
            ];
        }

        return [
            'ok'         => $code >= 200 && $code < 400,
            'http_code'  => $code,
            'body'       => (string)$body,
            'error'      => $code >= 400 ? "Unexpected HTTP status $code." : null,
            'retryable'  => false,
            'restricted' => false,
            'source_ref' => $url,
        ];
    }

    private function streamPost(string $url, array $fields): array
    {
        $ctx = stream_context_create([
            'http' => [
                'method'        => 'POST',
                'header'        => "Content-Type: application/x-www-form-urlencoded\r\nUser-Agent: AUResultHub/1.0\r\n",
                'content'       => http_build_query($fields),
                'timeout'       => $this->timeoutSec,
                'ignore_errors' => true,
            ],
            'ssl' => [
                'verify_peer'      => true,
                'verify_peer_name' => true,
            ],
        ]);

        $body = @file_get_contents($url, false, $ctx);
        $code = 0;
        if (isset($http_response_header) && is_array($http_response_header)) {
            foreach ($http_response_header as $hdr) {
                if (preg_match('#^HTTP/\S+\s+(\d{3})#i', $hdr, $m)) {
                    $code = (int)$m[1];
                }
            }
        }

        if ($body === false) {
            return [
                'ok'         => false,
                'http_code'  => $code,
                'body'       => '',
                'error'      => 'Unable to reach university server via HTTP stream.',
                'retryable'  => true,
                'restricted' => false,
                'source_ref' => $url,
            ];
        }

        return [
            'ok'         => $code >= 200 && $code < 400,
            'http_code'  => $code,
            'body'       => (string)$body,
            'error'      => $code >= 400 ? "Unexpected HTTP status $code." : null,
            'retryable'  => $code >= 500 || $code === 0,
            'restricted' => $code === 403 || $code === 429,
            'source_ref' => $url,
        ];
    }
}
