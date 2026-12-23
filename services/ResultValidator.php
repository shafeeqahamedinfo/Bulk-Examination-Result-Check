<?php
/**
 * ResultValidator
 * Validates faculties, register numbers, bulk input lists, and uploaded files.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';

class ResultValidator
{
    /**
     * Validate faculty name against supported faculties.
     */
    public static function validateFaculty(string $faculty): bool
    {
        return in_array(trim($faculty), SUPPORTED_FACULTIES, true);
    }

    /**
     * Validate a single Annamalai University Register Number.
     * Typical formats: alphanumeric 7-18 chars (e.g. 211310101001, E2210105, A2104512).
     */
    public static function validateRegisterNumber(string $regNo): bool
    {
        $clean = strtoupper(trim($regNo));
        if ($clean === '') {
            return false;
        }
        return (bool)preg_match('/^[A-Z0-9]{6,20}$/', $clean);
    }

    /**
     * Parse raw text (manual entry or copy-paste from Excel) into validated, deduplicated register numbers.
     * Separates by newline, comma, semicolon, tab, or whitespace.
     *
     * @return array{valid: string[], invalid: string[], duplicates_removed: int, total_raw: int}
     */
    public static function parseBulkInput(string $rawInput): array
    {
        $tokens = preg_split('/[\r\n,;\t\s]+/', trim($rawInput), -1, PREG_SPLIT_NO_EMPTY);
        if (!$tokens) {
            return [
                'valid'              => [],
                'invalid'            => [],
                'duplicates_removed' => 0,
                'total_raw'          => 0,
            ];
        }

        $seen = [];
        $valid = [];
        $invalid = [];
        $duplicates = 0;

        foreach ($tokens as $token) {
            $clean = strtoupper(trim($token));
            if ($clean === '') {
                continue;
            }
            if (isset($seen[$clean])) {
                $duplicates++;
                continue;
            }
            $seen[$clean] = true;

            if (self::validateRegisterNumber($clean)) {
                $valid[] = $clean;
            } else {
                $invalid[] = $clean;
            }
        }

        return [
            'valid'              => $valid,
            'invalid'            => $invalid,
            'duplicates_removed' => $duplicates,
            'total_raw'          => count($tokens),
        ];
    }

    /**
     * Extract register numbers from an uploaded CSV file.
     *
     * @return array{valid: string[], invalid: string[], duplicates_removed: int, total_raw: int}
     */
    public static function parseCsvFile(string $filePath): array
    {
        if (!is_readable($filePath)) {
            throw new RuntimeException('Uploaded CSV file cannot be read.');
        }

        $handle = fopen($filePath, 'rb');
        if ($handle === false) {
            throw new RuntimeException('Unable to open uploaded CSV file.');
        }

        $tokens = [];
        $rowIndex = 0;
        while (($row = fgetcsv($handle, 2000, ',')) !== false) {
            $rowIndex++;
            if (empty($row)) {
                continue;
            }
            $firstCell = trim((string)($row[0] ?? ''));
            // Remove UTF-8 BOM if present
            $firstCell = preg_replace('/^\xEF\xBB\xBF/', '', $firstCell);
            if ($firstCell === '') {
                continue;
            }
            // Skip common header row
            if ($rowIndex === 1 && preg_match('/^(reg|register|reg_no|register_number|roll)/i', $firstCell)) {
                continue;
            }
            $tokens[] = $firstCell;
        }
        fclose($handle);

        return self::parseBulkInput(implode("\n", $tokens));
    }

    /**
     * Extract register numbers from an uploaded XLSX file using ZipArchive + SimpleXML (no external library needed).
     *
     * @return array{valid: string[], invalid: string[], duplicates_removed: int, total_raw: int}
     */
    public static function parseXlsxFile(string $filePath): array
    {
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException('PHP ZipArchive extension is required to read .xlsx files on the server. Please upload CSV or use browser-side Excel parsing.');
        }

        $zip = new ZipArchive();
        if ($zip->open($filePath) !== true) {
            throw new RuntimeException('Invalid or corrupted XLSX file.');
        }

        $sharedStrings = [];
        $sharedXml = $zip->getFromName('xl/sharedStrings.xml');
        if ($sharedXml !== false) {
            $xml = @simplexml_load_string($sharedXml);
            if ($xml !== false) {
                foreach ($xml->si as $si) {
                    if (isset($si->t)) {
                        $sharedStrings[] = (string)$si->t;
                    } elseif (isset($si->r)) {
                        $str = '';
                        foreach ($si->r as $r) {
                            $str .= (string)$r->t;
                        }
                        $sharedStrings[] = $str;
                    }
                }
            }
        }

        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();

        if ($sheetXml === false) {
            throw new RuntimeException('Worksheet 1 not found inside XLSX file.');
        }

        $sheet = @simplexml_load_string($sheetXml);
        if ($sheet === false || !isset($sheet->sheetData->row)) {
            throw new RuntimeException('Unable to parse worksheet XML.');
        }

        $tokens = [];
        $rowIndex = 0;
        foreach ($sheet->sheetData->row as $row) {
            $rowIndex++;
            if (!isset($row->c[0])) {
                continue;
            }
            $cell = $row->c[0];
            $type = (string)($cell['t'] ?? '');
            $val = '';

            if ($type === 's') {
                $idx = (int)$cell->v;
                $val = $sharedStrings[$idx] ?? '';
            } elseif ($type === 'inlineStr') {
                $val = (string)($cell->is->t ?? '');
            } else {
                $val = (string)($cell->v ?? '');
            }

            $val = trim($val);
            if ($val === '') {
                continue;
            }
            if ($rowIndex === 1 && preg_match('/^(reg|register|reg_no|register_number|roll)/i', $val)) {
                continue;
            }
            $tokens[] = $val;
        }

        return self::parseBulkInput(implode("\n", $tokens));
    }

    /**
     * Validate an uploaded file's size, MIME/extension, and safety.
     */
    public static function validateUploadedFile(array $file, array $allowedExtensions = ['csv', 'xlsx', 'txt']): string
    {
        if (!isset($file['error']) || $file['error'] !== UPLOAD_ERR_OK) {
            throw new RuntimeException('File upload error (code: ' . ($file['error'] ?? 'unknown') . ').');
        }
        if (($file['size'] ?? 0) <= 0 || ($file['size'] ?? 0) > MAX_UPLOAD_BYTES) {
            throw new RuntimeException('File size must be between 1 byte and ' . (MAX_UPLOAD_BYTES / 1024 / 1024) . ' MB.');
        }
        $ext = strtolower(pathinfo((string)($file['name'] ?? ''), PATHINFO_EXTENSION));
        if (!in_array($ext, $allowedExtensions, true)) {
            throw new RuntimeException('Unsupported file type. Allowed: ' . implode(', ', $allowedExtensions));
        }
        if (!is_uploaded_file((string)$file['tmp_name']) && !file_exists((string)$file['tmp_name'])) {
            throw new RuntimeException('Uploaded temporary file is missing.');
        }
        return $ext;
    }
}
