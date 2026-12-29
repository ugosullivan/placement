<?php

namespace App\Services\Cv;

use Illuminate\Support\Facades\Storage;
use Smalot\PdfParser\Parser;
use Throwable;
use ZipArchive;

/** Reads the text out of an uploaded CV (PDF or Word .docx) so it can be compared with an advert. */
class CvFileReader
{
    public const TYPES = [
        'application/pdf',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    ];

    /** Largest unpacked Word document read, in bytes. */
    private const MAX_XML = 20_000_000;

    /** The text, or '' when there is none to read (a scanned or damaged file). */
    public function text(string $path): string
    {
        try {
            $file = Storage::disk('local')->path($path);
            $text = str_ends_with(strtolower($path), '.docx') ? $this->docx($file) : (new Parser)->parseFile($file)->getText();

            return trim(mb_scrub($text, 'UTF-8'));
        } catch (Throwable $e) {
            report($e);

            return '';
        }
    }

    private function docx(string $file): string
    {
        $zip = new ZipArchive;

        if ($zip->open($file) !== true) {
            return '';
        }

        $size = $zip->statName('word/document.xml')['size'] ?? 0;
        $xml = $size > 0 && $size <= self::MAX_XML ? (string) $zip->getFromName('word/document.xml') : '';
        $zip->close();

        $xml = preg_replace('/<w:(tab|br|cr)\b[^>]*>|<\/w:p>/', "\n", $xml);

        return html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_XML1, 'UTF-8');
    }
}
