<?php

namespace Code16\Sharp\Form\Fields\Formatters;

use Code16\Sharp\Form\Fields\SharpFormField;
use Code16\Sharp\Utils\Fields\Formatters\FormatsLocalizedValue;
use Normalizer;

abstract class SharpFieldFormatter
{
    use FormatsLocalizedValue;

    protected ?string $instanceId = null;

    public function setInstanceId(?string $instanceId): static
    {
        $this->instanceId = $instanceId;

        return $this;
    }

    abstract public function toFront(SharpFormField $field, $value);

    abstract public function fromFront(SharpFormField $field, string $attribute, $value);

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
