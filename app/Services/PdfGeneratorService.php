<?php

namespace App\Services;

class PdfGeneratorService
{
    public function generateDocumentPdf(string $title, array $lines): string
    {
        $escapePdf = static fn (string $text): string => str_replace(
            ['\\', '(', ')'],
            ['\\\\', '\\(', '\\)'],
            preg_replace('/[^\x20-\x7E]/', ' ', $text) ?? ''
        );

        $streamParts = [
            'BT',
            '/F1 14 Tf',
            '50 770 Td',
            '(' . $escapePdf($title) . ') Tj',
            '/F1 10 Tf',
        ];

        foreach ($lines as $line) {
            $streamParts[] = '0 -20 Td';
            $streamParts[] = '(' . $escapePdf($line) . ') Tj';
        }

        $streamParts[] = 'ET';
        $stream = implode("\n", $streamParts);

        $objects = [
            '1 0 obj<< /Type /Catalog /Pages 2 0 R >>endobj',
            '2 0 obj<< /Type /Pages /Kids [3 0 R] /Count 1 >>endobj',
            '3 0 obj<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>endobj',
            '4 0 obj<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>endobj',
            "5 0 obj<< /Length " . strlen($stream) . " >>stream\n{$stream}\nendstream endobj",
        ];

        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $obj) {
            $offsets[] = strlen($pdf);
            $pdf .= $obj . "\n";
        }

        $xref = strlen($pdf);
        $pdf .= 'xref' . "\n" . '0 ' . (count($objects) + 1) . "\n" . "0000000000 65535 f \n";
        for ($i = 1, $len = count($offsets); $i < $len; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        $pdf .= 'trailer<< /Size ' . (count($objects) + 1) . " /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF";

        return $pdf;
    }
}
