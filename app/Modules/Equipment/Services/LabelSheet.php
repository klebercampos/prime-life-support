<?php

declare(strict_types=1);

namespace App\Modules\Equipment\Services;

use App\Core\Settings;
use App\Modules\Equipment\Services\Qr\QrCode;

/**
 * One A4 sheet of labels. The QR image is built locally from the public code.
 */
final class LabelSheet
{
    public const WIDTH_KEY = 'equipment.label_width_mm';
    public const HEIGHT_KEY = 'equipment.label_height_mm';
    public const DEFAULT_WIDTH_MM = 70.0;
    public const DEFAULT_HEIGHT_MM = 40.0;

    /**
     * @param array<string, mixed> $config
     */
    public function __construct(
        private readonly array $config
    ) {
    }

    /**
     * @param list<array{product_name: string, model: string, public_code: string}> $items
     * @return list<string>
     */
    public function payloads(array $items): array
    {
        $base = (string) ($this->config['app']['url'] ?? '');
        $urls = [];
        foreach ($items as $item) {
            $urls[] = EquipmentLinks::openUrl($base, (string) $item['public_code']);
        }

        return $urls;
    }

    /**
     * @param list<array{product_name: string, model: string, public_code: string}> $items
     */
    public function render(array $items): string
    {
        $width = $this->millimeters(self::WIDTH_KEY, self::DEFAULT_WIDTH_MM);
        $height = $this->millimeters(self::HEIGHT_KEY, self::DEFAULT_HEIGHT_MM);
        $payloads = $this->payloads($items);
        $labels = [];
        foreach ($items as $i => $item) {
            $name = trim((string) $item['product_name']);
            if ($name === '') {
                $name = trim((string) $item['model']);
            }
            $gray = QrCode::gray($payloads[$i], 4, 2);
            $labels[] = [
                'name' => $name,
                'code' => (string) $item['public_code'],
                'image' => $gray,
            ];
        }

        return $this->pdf($labels, $width, $height);
    }

    private function millimeters(string $key, float $default): float
    {
        $raw = Settings::get($key, (string) $default);
        $value = (float) $raw;
        if ($value < 20 || $value > 120) {
            return $default;
        }

        return $value;
    }

    /**
     * @param list<array{name: string, code: string, image: array{width: int, height: int, pixels: string}}> $labels
     */
    private function pdf(array $labels, float $labelMmW, float $labelMmH): string
    {
        $pageW = 595.28;
        $pageH = 841.89;
        $mm = 72 / 25.4;
        $labelW = $labelMmW * $mm;
        $labelH = $labelMmH * $mm;
        $margin = 8 * $mm;
        $gap = 2 * $mm;
        $cols = max(1, (int) floor(($pageW - 2 * $margin + $gap) / ($labelW + $gap)));
        $rows = max(1, (int) floor(($pageH - 2 * $margin + $gap) / ($labelH + $gap)));
        $perPage = $cols * $rows;
        $pages = $labels === [] ? [[]] : array_chunk($labels, $perPage);

        $objects = [];
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $fontId = 3;
        $objects[$fontId] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>';
        $next = 4;
        $pageIds = [];
        $contentIds = [];

        foreach ($pages as $pageLabels) {
            $imageIds = [];
            $xObjects = '';
            foreach ($pageLabels as $index => $label) {
                $image = $label['image'];
                $stream = gzcompress($image['pixels'], 6);
                $id = $next++;
                $imageIds[$index] = $id;
                $objects[$id] = "<< /Type /XObject /Subtype /Image /Width {$image['width']} /Height {$image['height']}"
                    . " /ColorSpace /DeviceGray /BitsPerComponent 8 /Filter /FlateDecode /Length " . strlen($stream) . " >>\nstream\n"
                    . $stream . "\nendstream";
                $xObjects .= '/Im' . $index . ' ' . $id . ' 0 R ';
            }
            $content = $this->pageContent($pageLabels, $labelW, $labelH, $margin, $gap, $cols, $pageH);
            $contentId = $next++;
            $pageId = $next++;
            $objects[$contentId] = '<< /Length ' . strlen($content) . " >>\nstream\n" . $content . "\nendstream";
            $objects[$pageId] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' . $this->num($pageW) . ' ' . $this->num($pageH) . ']'
                . ' /Resources << /Font << /F1 ' . $fontId . ' 0 R >> /XObject << ' . $xObjects . ' >> >>'
                . ' /Contents ' . $contentId . ' 0 R >>';
            $pageIds[] = $pageId;
            $contentIds[] = $contentId;
        }
        unset($contentIds);
        $kids = implode(' ', array_map(static fn (int $id): string => $id . ' 0 R', $pageIds));
        $objects[2] = '<< /Type /Pages /Count ' . count($pageIds) . ' /Kids [' . $kids . '] >>';

        ksort($objects);
        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        $max = max(array_keys($objects));
        for ($id = 1; $id <= $max; $id++) {
            $offsets[$id] = strlen($pdf);
            $pdf .= $id . " 0 obj\n" . ($objects[$id] ?? '<< >>') . "\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 " . ($max + 1) . "\n";
        $pdf .= "0000000000 65535 f \n";
        for ($id = 1; $id <= $max; $id++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$id]);
        }
        $pdf .= "trailer\n<< /Size " . ($max + 1) . " /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF";

        return $pdf;
    }

    /**
     * @param list<array{name: string, code: string, image: array{width: int, height: int, pixels: string}}> $labels
     */
    private function pageContent(array $labels, float $labelW, float $labelH, float $margin, float $gap, int $cols, float $pageH): string
    {
        $ops = '';
        foreach ($labels as $index => $label) {
            $col = $index % $cols;
            $row = intdiv($index, $cols);
            $x = $margin + $col * ($labelW + $gap);
            $yTop = $pageH - $margin - $row * ($labelH + $gap);
            $y = $yTop - $labelH;
            $pad = 2.2;
            $qr = min($labelH - 2 * $pad, $labelW * 0.46);
            $ops .= "q\n" . $this->num($qr) . " 0 0 " . $this->num($qr) . " "
                . $this->num($x + $pad) . " " . $this->num($y + ($labelH - $qr) / 2) . " cm /Im{$index} Do Q\n";
            $textX = $x + $pad + $qr + 3;
            $name = $this->pdfText($this->clip($label['name'], 42));
            $code = $this->pdfText($label['code']);
            $ops .= "BT /F1 8 Tf " . $this->num($textX) . " " . $this->num($y + $labelH * 0.62) . " Td ({$name}) Tj ET\n";
            $ops .= "BT /F1 7 Tf " . $this->num($textX) . " " . $this->num($y + $labelH * 0.38) . " Td ({$code}) Tj ET\n";
        }

        return $ops;
    }

    private function clip(string $text, int $max): string
    {
        if (mb_strlen($text) <= $max) {
            return $text;
        }

        return mb_substr($text, 0, $max - 1) . '…';
    }

    private function pdfText(string $text): string
    {
        $converted = iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text);
        if ($converted === false || $converted === '') {
            $converted = preg_replace('/[^\x20-\x7E]/', '?', $text) ?? $text;
        }

        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $converted);
    }

    private function num(float $value): string
    {
        $text = number_format($value, 2, '.', '');

        return rtrim(rtrim($text, '0'), '.');
    }
}
