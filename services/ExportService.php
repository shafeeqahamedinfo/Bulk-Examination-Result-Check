<?php
/**
 * ExportService
 * Generates CSV, Excel (.xls SpreadsheetML), and PDF downloads for student results and analytics reports.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

class ExportService
{
    /**
     * Stream an Excel-compatible CSV (UTF-8 with BOM) or SpreadsheetML .xls file.
     */
    public static function streamExcel(string $filename, array $headers, array $rows, string $format = 'csv'): void
    {
        $safeName = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $filename);

        if ($format === 'xls') {
            header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
            header('Content-Disposition: attachment; filename="' . $safeName . '.xls"');
            header('Cache-Control: max-age=0');

            echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
            echo '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet" xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">';
            echo '<Worksheet ss:Name="Results"><Table>';

            echo '<Row>';
            foreach ($headers as $h) {
                echo '<Cell><Data ss:Type="String">' . htmlspecialchars((string)$h, ENT_XML1, 'UTF-8') . '</Data></Cell>';
            }
            echo '</Row>';

            foreach ($rows as $row) {
                echo '<Row>';
                foreach ($row as $cell) {
                    $type = is_numeric($cell) ? 'Number' : 'String';
                    echo '<Cell><Data ss:Type="' . $type . '">' . htmlspecialchars((string)$cell, ENT_XML1, 'UTF-8') . '</Data></Cell>';
                }
                echo '</Row>';
            }

            echo '</Table></Worksheet></Workbook>';
            exit;
        }

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $safeName . '.csv"');
        header('Cache-Control: max-age=0');

        $out = fopen('php://output', 'wb');
        // UTF-8 BOM for Excel
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, $headers);
        foreach ($rows as $row) {
            fputcsv($out, $row);
        }
        fclose($out);
        exit;
    }

    /**
     * Generate and stream a lightweight, standards-compliant PDF 1.4 document using pure PHP (no external dependencies).
     *
     * @param string $title Document heading
     * @param string[] $lines Lines of monospaced/clean text to render across pages
     */
    public static function streamSimplePdf(string $filename, string $title, array $lines): void
    {
        $safeName = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $filename);

        // Paginate lines (52 lines per A4 page)
        $allLines = array_merge([$title, str_repeat('=', min(85, strlen($title) + 10)), ''], $lines);
        $pages = array_chunk($allLines, 52);
        if (empty($pages)) {
            $pages = [[$title]];
        }

        $objects = [];
        // 1: Catalog, 2: Pages, 3: Font (Courier / Helvetica)
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Courier >>';

        $pageObjIds = [];
        $nextId = 4;

        foreach ($pages as $pageLines) {
            $contentId = $nextId++;
            $pageId = $nextId++;
            $pageObjIds[] = $pageId;

            $stream = "BT\n/F1 9 Tf\n40 800 Td\n13 TL\n";
            foreach ($pageLines as $line) {
                $escaped = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], (string)$line);
                // Strip non-ASCII for PDF Type1 safety
                $escaped = preg_replace('/[^\x20-\x7E]/', ' ', $escaped);
                $stream .= '(' . $escaped . ") Tj\nT*\n";
            }
            $stream .= "ET\n";

            $objects[$contentId] = "<< /Length " . strlen($stream) . " >>\nstream\n" . $stream . "endstream";
            $objects[$pageId] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R >> >> /Contents $contentId 0 R >>";
        }

        $kids = implode(' ', array_map(fn($id) => "$id 0 R", $pageObjIds));
        $objects[2] = "<< /Type /Pages /Kids [$kids] /Count " . count($pageObjIds) . " >>";

        ksort($objects);

        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "$id 0 obj\n$body\nendobj\n";
        }

        $xrefOffset = strlen($pdf);
        $count = count($objects) + 1;
        $pdf .= "xref\n0 $count\n";
        $pdf .= "0000000000 65535 f \n";
        for ($i = 1; $i < $count; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }

        $pdf .= "trailer\n<< /Size $count /Root 1 0 R >>\n";
        $pdf .= "startxref\n$xrefOffset\n%%EOF";

        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $safeName . '.pdf"');
        header('Content-Length: ' . strlen($pdf));
        echo $pdf;
        exit;
    }
}
