<?php

declare(strict_types=1);

namespace App\Modules\Portal\Services;

/**
 * One-page text PDF built in process. Used for the participant RMA sheet.
 */
final class PlainPdf
{
    /**
     * @param list<string> $lines
     */
    public static function page(array $lines): string
    {
        $stream = "BT\n/F1 12 Tf\n";
        $y = 760;
        foreach ($lines as $line) {
            $text = self::pdfText($line);
            $stream .= '1 0 0 1 48 ' . $y . ' Tm (' . $text . ") Tj\n";
            $y -= 18;
            if ($y < 48) {
                break;
            }
        }
        $stream .= "ET";
        $length = strlen($stream);

        $objects = [
            "1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n",
            "2 0 obj\n<< /Type /Pages /Count 1 /Kids [3 0 R] >>\nendobj\n",
            "3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>\nendobj\n",
            "4 0 obj\n<< /Length {$length} >>\nstream\n{$stream}\nendstream\nendobj\n",
            "5 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>\nendobj\n",
        ];

        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $object) {
            $offsets[] = strlen($pdf);
            $pdf .= $object;
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objects) + 1) . "\n";
        $pdf .= "0000000000 65535 f \n";
        for ($i = 1, $count = count($objects); $i <= $count; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        $pdf .= "trailer\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R >>\n";
        $pdf .= "startxref\n{$xref}\n%%EOF";

        return $pdf;
    }

    private static function pdfText(string $line): string
    {
        $converted = iconv('UTF-8', 'Windows-1252//TRANSLIT', $line);
        $raw = $converted === false ? $line : $converted;
        $raw = preg_replace('/[^\x20-\x7E\x80-\xFF]/', ' ', $raw) ?? '';

        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $raw);
    }
}
