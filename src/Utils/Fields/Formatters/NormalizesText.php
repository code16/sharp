<?php

namespace Code16\Sharp\Utils\Fields\Formatters;

use Normalizer;

trait NormalizesText
{
    /**
     * Compose decomposed characters (e.g. "e" followed by a combining accent, as macOS may produce
     * when typing or pasting) so that the stored text can be searched, sorted and compared.
     */
    protected function normalizeText(string $text): string
    {
        // Normalizer::normalize() returns false on invalid UTF-8: keep the text as is
        return Normalizer::normalize($text, Normalizer::FORM_C) ?: $text;
    }
}
