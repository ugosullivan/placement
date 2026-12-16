<?php

namespace App\Support;

/**
 * Turns an HTML advert into one line of plain text: tags become spaces (so
 * "<li>12 months</li><li>full-time</li>" does not read "12 monthsfull-time"),
 * entities are decoded, non-breaking spaces and curly quotes are made plain.
 */
class PlainText
{
    public static function from(?string $html): string
    {
        $text = (string) $html;
        $text = preg_replace('/<(br|\/?(p|div|li|ul|ol|h[1-6]|tr|td|th|section|article))\b[^>]*>/i', ' , ', $text);
        $text = preg_replace('/<[^>]+>/', ' ', $text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace(["\u{2019}", "\u{2018}", "\u{201C}", "\u{201D}", "\u{2013}", "\u{2014}"], ["'", "'", '"', '"', '-', '-'], $text);
        $text = preg_replace('/[\s\x{A0}\x{200B}]+/u', ' ', $text) ?? $text;
        // Block tags leave " , " so "<td>Start</td><td>June 2027</td>" stays one
        // phrase; tidy the repeats and any comma after a full stop.
        $text = preg_replace('/\s*,(\s*,)+/', ',', $text);
        $text = preg_replace('/\s+,/', ',', $text);
        $text = preg_replace('/([.!?:;]),/', '$1', $text);

        return trim($text, ' ,');
    }
}
