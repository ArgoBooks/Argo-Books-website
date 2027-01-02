<?php
// A small PDF writer for text documents, such as a partner's monthly report and a signed agreement, using the two Helvetica faces every PDF reader has built in.

/**
 * Lays out blocks on US Letter pages and returns the PDF's bytes. Each block is a list whose first item is its type:
 * - ['title', text], ['h2', text], ['p', text], ['small', text], ['li', text]
 * - ['kv', [[label, value], ...]] for label and value rows
 * - ['table', ['headers' => [...], 'rows' => [[...], ...], 'align' => ['l', 'r', ...], 'widths' => [fractions]]]
 * - ['space', points], ['rule']
 * $meta takes title, for the document's properties, and footer, the small line at the foot of every page beside its page number.
 */
function pdf_document(array $blocks, array $meta = []): string
{
    $writer = new PartnerPdfWriter();
    foreach ($blocks as $block) {
        $writer->block($block);
    }
    return $writer->output((string) ($meta['title'] ?? 'Document'), (string) ($meta['footer'] ?? ''));
}

final class PartnerPdfWriter
{
    private const WIDTH = 612.0;
    private const HEIGHT = 792.0;
    private const MARGIN = 56.0;
    private const BOTTOM = 76.0;

    private const INK = '0.07 0.09 0.15';
    private const TEXT = '0.22 0.25 0.32';
    private const MUTED = '0.42 0.45 0.50';
    private const LINE = '0.88 0.90 0.93';
    private const FILL = '0.95 0.96 0.98';

    /** Helvetica and Helvetica-Bold widths for character codes 32 to 126, in thousandths of the font size. */
    private const WIDTHS = [
        'F1' => [278, 278, 355, 556, 556, 889, 667, 191, 333, 333, 389, 584, 278, 333, 278, 278, 556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 278, 278, 584, 584, 584, 556, 1015, 667, 667, 722, 722, 667, 611, 778, 722, 278, 500, 667, 556, 833, 722, 778, 667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 278, 278, 278, 469, 556, 333, 556, 556, 500, 556, 556, 278, 556, 556, 222, 222, 500, 222, 833, 556, 556, 556, 556, 333, 500, 278, 556, 500, 722, 500, 500, 500, 334, 260, 334, 584],
        'F2' => [278, 333, 474, 556, 556, 889, 722, 238, 333, 333, 389, 584, 278, 333, 278, 278, 556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 333, 333, 584, 584, 584, 611, 975, 722, 722, 722, 722, 667, 611, 778, 722, 278, 556, 722, 611, 833, 722, 778, 667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 333, 278, 333, 584, 556, 333, 556, 611, 556, 611, 556, 333, 611, 611, 278, 278, 556, 278, 889, 611, 611, 611, 611, 389, 556, 333, 611, 556, 778, 556, 556, 500, 389, 280, 389, 584],
    ];

    /** @var list<string> each page's content stream */
    private array $pages = [];
    private string $page = '';
    private float $y = 0.0;

    public function __construct()
    {
        $this->newPage();
    }

    public function block(array $block): void
    {
        $type = $block[0] ?? '';
        $value = $block[1] ?? null;
        match ($type) {
            'title' => $this->paragraph((string) $value, 'F2', 20, self::INK, 26, 0, 10),
            'h2' => $this->heading((string) $value),
            'p' => $this->paragraph((string) $value, 'F1', 10.5, self::TEXT, 15, 0, 8),
            'small' => $this->paragraph((string) $value, 'F1', 8.5, self::MUTED, 12, 0, 6),
            'li' => $this->listItem((string) $value),
            'kv' => $this->keyValues((array) $value),
            'table' => $this->table((array) $value),
            'space' => $this->y -= (float) $value,
            'rule' => $this->rule(),
            default => throw new InvalidArgumentException("Unknown PDF block $type"),
        };
    }

    public function output(string $title, string $footer): string
    {
        $this->pages[] = $this->page;
        $count = count($this->pages);
        foreach ($this->pages as $i => $content) {
            $line = trim($footer . ($footer === '' ? '' : '    ') . 'Page ' . ($i + 1) . ' of ' . $count);
            $this->pages[$i] = $content . $this->textOp(self::MARGIN, 40, 'F1', 8, self::MUTED, $line);
        }

        $objects = [];
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $kids = [];
        for ($i = 0; $i < $count; $i++) {
            $kids[] = (6 + $i * 2) . ' 0 R';
        }
        $objects[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . $count . ' >>';
        $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        $objects[5] = '<< /Title (' . $this->escape($title) . ') /Producer (Argo Books) /CreationDate (D:' . gmdate('YmdHis') . 'Z) >>';
        foreach ($this->pages as $i => $content) {
            $pageId = 6 + $i * 2;
            $objects[$pageId] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' . self::WIDTH . ' ' . self::HEIGHT . '] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents ' . ($pageId + 1) . ' 0 R >>';
            $objects[$pageId + 1] = '<< /Length ' . strlen($content) . " >>\nstream\n" . $content . "\nendstream";
        }

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= $id . " 0 obj\n" . $body . "\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }
        $pdf .= "trailer\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R /Info 5 0 R >>\nstartxref\n" . $xref . "\n%%EOF\n";
        return $pdf;
    }

    private function newPage(): void
    {
        if ($this->page !== '') {
            $this->pages[] = $this->page;
        }
        $this->page = '';
        $this->y = self::HEIGHT - self::MARGIN;
    }

    private function room(float $height): void
    {
        if ($this->y - $height < self::BOTTOM) {
            $this->newPage();
        }
    }

    private function heading(string $text): void
    {
        $this->y -= 8;
        $this->room(40);
        $this->paragraph($text, 'F2', 13, self::INK, 18, 0, 6);
    }

    private function paragraph(string $text, string $font, float $size, string $color, float $leading, float $indent, float $after): void
    {
        foreach ($this->wrap($text, $font, $size, self::WIDTH - 2 * self::MARGIN - $indent) as $line) {
            $this->room($leading);
            $this->y -= $leading;
            $this->page .= $this->textOp(self::MARGIN + $indent, $this->y + ($leading - $size) / 2, $font, $size, $color, $line);
        }
        $this->y -= $after;
    }

    private function listItem(string $text): void
    {
        $this->room(15);
        $this->page .= $this->textOp(self::MARGIN + 4, $this->y - 15 + 2.25, 'F1', 10.5, self::TEXT, "\u{2022}");
        $this->paragraph($text, 'F1', 10.5, self::TEXT, 15, 16, 3);
    }

    private function keyValues(array $rows): void
    {
        $content = self::WIDTH - 2 * self::MARGIN;
        $labelWidth = 150.0;
        foreach ($rows as [$label]) {
            $labelWidth = max($labelWidth, $this->measure((string) $label, 'F1', 10) + 16);
        }
        $labelWidth = min($labelWidth, $content * 0.45);
        $valueWidth = $content - $labelWidth;
        foreach ($rows as [$label, $value]) {
            $lines = $this->wrap((string) $value, 'F2', 10, $valueWidth);
            $labels = $this->wrap((string) $label, 'F1', 10, $labelWidth - 12);
            $height = max(1, count($lines), count($labels)) * 14 + 6;
            $this->room($height);
            $top = $this->y;
            foreach ($labels as $i => $line) {
                $this->page .= $this->textOp(self::MARGIN, $top - 14 * ($i + 1) + 2, 'F1', 10, self::MUTED, $line);
            }
            foreach ($lines as $i => $line) {
                $this->page .= $this->textOp(self::MARGIN + $labelWidth, $top - 14 * ($i + 1) + 2, 'F2', 10, self::INK, $line);
            }
            $this->y -= $height;
        }
        $this->y -= 6;
    }

    private function table(array $table): void
    {
        $headers = $table['headers'] ?? [];
        $rows = $table['rows'] ?? [];
        $columns = max(count($headers), count($rows[0] ?? []));
        if ($columns === 0) {
            return;
        }
        $align = $table['align'] ?? [];
        $fractions = $table['widths'] ?? array_fill(0, $columns, 1 / $columns);
        $total = self::WIDTH - 2 * self::MARGIN;
        $widths = array_map(fn($f) => $total * $f / array_sum($fractions), $fractions);

        $drawRow = function (array $cells, string $font, float $size, string $color, bool $fill) use ($widths, $align, $columns): void {
            $wrapped = [];
            for ($c = 0; $c < $columns; $c++) {
                $wrapped[$c] = $this->wrap((string) ($cells[$c] ?? ''), $font, $size, $widths[$c] - 12);
            }
            $lines = max(array_map('count', $wrapped)) ?: 1;
            $height = $lines * ($size + 4) + 10;
            $this->room($height);
            $top = $this->y;
            if ($fill) {
                $this->page .= sprintf("%s rg %.2f %.2f %.2f %.2f re f\n", self::FILL, self::MARGIN, $top - $height, array_sum($widths), $height);
            }
            $x = self::MARGIN;
            for ($c = 0; $c < $columns; $c++) {
                foreach ($wrapped[$c] as $i => $line) {
                    $lineX = ($align[$c] ?? 'l') === 'r' ? $x + $widths[$c] - 6 - $this->measure($line, $font, $size) : $x + 6;
                    $this->page .= $this->textOp($lineX, $top - 5 - ($size + 4) * ($i + 1) + 3, $font, $size, $color, $line);
                }
                $x += $widths[$c];
            }
            $this->y -= $height;
            $this->page .= sprintf("%s RG 0.6 w %.2f %.2f m %.2f %.2f l S\n", self::LINE, self::MARGIN, $this->y, self::MARGIN + array_sum($widths), $this->y);
        };

        if ($headers !== []) {
            $drawRow(array_map('strtoupper', $headers), 'F2', 8, self::MUTED, true);
        }
        foreach ($rows as $i => $row) {
            $last = $i === count($rows) - 1 && !empty($table['total_last']);
            $drawRow($row, $last ? 'F2' : 'F1', 9.5, $last ? self::INK : self::TEXT, $last);
        }
        $this->y -= 10;
    }

    private function rule(): void
    {
        $this->room(16);
        $this->y -= 8;
        $this->page .= sprintf("%s RG 0.6 w %.2f %.2f m %.2f %.2f l S\n", self::LINE, self::MARGIN, $this->y, self::WIDTH - self::MARGIN, $this->y);
        $this->y -= 8;
    }

    /** @return list<string> */
    private function wrap(string $text, string $font, float $size, float $width): array
    {
        $lines = [];
        foreach (preg_split('/\R/u', $text) as $paragraph) {
            $line = '';
            foreach (preg_split('/ +/u', $paragraph) as $word) {
                $candidate = $line === '' ? $word : $line . ' ' . $word;
                if ($line !== '' && $this->measure($candidate, $font, $size) > $width) {
                    $lines[] = $line;
                    $line = $word;
                } else {
                    $line = $candidate;
                }
            }
            $lines[] = $line;
        }
        return $lines;
    }

    private function measure(string $text, string $font, float $size): float
    {
        $units = 0;
        $bytes = $this->encode($text);
        for ($i = 0, $n = strlen($bytes); $i < $n; $i++) {
            $code = ord($bytes[$i]);
            $units += self::WIDTHS[$font][$code - 32] ?? 556;
        }
        return $units * $size / 1000;
    }

    private function textOp(float $x, float $y, string $font, float $size, string $color, string $text): string
    {
        return sprintf("BT %s rg /%s %.2f Tf 1 0 0 1 %.2f %.2f Tm (%s) Tj ET\n", $color, $font, $size, $x, $y, $this->escape($text));
    }

    /** UTF-8 text in the Windows-1252 bytes the built-in fonts read, with anything they lack as a question mark. */
    private function encode(string $text): string
    {
        $converted = @mb_convert_encoding($text, 'Windows-1252', 'UTF-8');
        return is_string($converted) ? $converted : preg_replace('/[^\x20-\x7E]/', '?', $text);
    }

    private function escape(string $text): string
    {
        return strtr($this->encode($text), ['\\' => '\\\\', '(' => '\\(', ')' => '\\)', "\r" => '', "\n" => ' ']);
    }
}
