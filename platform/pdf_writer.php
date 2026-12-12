<?php
/**
 * Very small PDF writer (PDF 1.4, A4, Helvetica).
 * No library and no internet access are needed. Text and lines only.
 */
class SimplePdf
{
    private float $width = 595.28;
    private float $height = 841.89;
    private array $streams = [];
    private string $current = '';
    private string $title = 'Document';

    public function __construct(string $title = 'Document')
    {
        $this->title = $title;
    }

    private function num(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }

    public function addPage(): void
    {
        if ($this->current !== '') {
            $this->streams[] = $this->current;
        }
        $this->current = '';
    }

    private function encode(string $text): string
    {
        $text = str_replace(
            ['—', '–', '·', '’', '‘', '“', '”', '…', '−', '×'],
            ['-', '-', '-', "'", "'", '"', '"', '...', '-', 'x'],
            $text
        );
        $text = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text) ?: $text;
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);
    }

    /** Write text with $top measured from the top of the page. */
    public function text(float $x, float $top, float $size, string $text, bool $bold = false): void
    {
        $font = $bold ? '/F2' : '/F1';
        $this->current .= 'BT ' . $font . ' ' . $this->num($size) . ' Tf '
            . '1 0 0 1 ' . $this->num($x) . ' ' . $this->num($this->height - $top) . ' Tm ('
            . $this->encode($text) . ") Tj ET\n";
    }

    /** Right aligned text that ends at $right. */
    public function textRight(float $right, float $top, float $size, string $text, bool $bold = false): void
    {
        $width = strlen($this->encode($text)) * $size * 0.5;
        $this->text(max(20, $right - $width), $top, $size, $text, $bold);
    }

    public function line(float $x1, float $top1, float $x2, float $top2, float $weight = 0.6): void
    {
        $this->current .= $this->num($weight) . ' w '
            . $this->num($x1) . ' ' . $this->num($this->height - $top1) . ' m '
            . $this->num($x2) . ' ' . $this->num($this->height - $top2) . " l S\n";
    }

    public function output(): string
    {
        $this->streams[] = $this->current;
        $pages = $this->streams;
        $count = count($pages);
        $objects = [];

        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $kids = [];
        for ($i = 0; $i < $count; $i++) {
            $kids[] = (3 + 2 * $i) . ' 0 R';
        }
        $objects[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . $count . ' >>';

        $font1 = 3 + 2 * $count;
        $font2 = 4 + 2 * $count;

        foreach ($pages as $i => $stream) {
            $pageObj = 3 + 2 * $i;
            $contentObj = 4 + 2 * $i;
            $objects[$pageObj] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595.28 841.89] '
                . '/Resources << /Font << /F1 ' . $font1 . ' 0 R /F2 ' . $font2 . ' 0 R >> >> '
                . '/Contents ' . $contentObj . ' 0 R >>';
            $objects[$contentObj] = "<< /Length " . strlen($stream) . " >>\nstream\n" . $stream . "endstream";
        }

        $objects[$font1] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objects[$font2] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';

        $total = $font2;
        $pdf = "%PDF-1.4\n";
        $offsets = [];
        for ($i = 1; $i <= $total; $i++) {
            $offsets[$i] = strlen($pdf);
            $pdf .= $i . " 0 obj\n" . $objects[$i] . "\nendobj\n";
        }

        $xref = strlen($pdf);
        $pdf .= 'xref' . "\n" . '0 ' . ($total + 1) . "\n";
        $pdf .= "0000000000 65535 f \n";
        for ($i = 1; $i <= $total; $i++) {
            $pdf .= str_pad((string)$offsets[$i], 10, '0', STR_PAD_LEFT) . " 00000 n \n";
        }
        $pdf .= "trailer\n<< /Size " . ($total + 1) . " /Root 1 0 R /Info << /Title (" . $this->encode($this->title) . ") >> >>\n";
        $pdf .= "startxref\n" . $xref . "\n%%EOF";

        return $pdf;
    }
}
