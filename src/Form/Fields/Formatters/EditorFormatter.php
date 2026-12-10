<?php

namespace Code16\Sharp\Form\Fields\Formatters;

use Code16\Sharp\Exceptions\Form\SharpFormFieldDataException;
use Code16\Sharp\Form\Fields\SharpFormEditorField;
use Code16\Sharp\Form\Fields\SharpFormField;
use Code16\Sharp\Utils\Fields\Formatters\NormalizesText;
use Code16\Sharp\Utils\Sanitization\FormatsSanitizedValue;
use Code16\Sharp\Utils\Uploads\UploadPathGuard;
use Illuminate\Support\Collection;

class EditorFormatter extends SharpFieldFormatter implements FormatsAfterUpdate
{
    use FormatsSanitizedValue;
    use NormalizesText;

    /**
     * @param  SharpFormEditorField  $field
     *
     * @throws SharpFormFieldDataException
     */
    public function toFront(SharpFormField $field, $value)
    {
        $this->guardAgainstInvalidLocalizedValue($field, $value);

        return collect([
            'text' => $this->maybeLocalized($field, $value),
        ])
            ->pipeThrough([
                fn (Collection $collection) => $collection->merge(
                    $this->editorUploadsFormatter()->toFront($field, $collection['text'])
                ),
                fn (Collection $collection) => $collection->merge(
                    $this->editorEmbedsFormatter()->toFront($field, $collection['text'])
                ),
            ])
            ->toArray();
    }

    /**
     * @param  SharpFormEditorField  $field
     */
    public function fromFront(SharpFormField $field, string $attribute, $value)
    {
        if ($value === null) {
            return null;
        }

        if (is_string($value)) {
            $value = ['text' => $value];
        }

        // The content is normalized and sanitized first, so that existing files referenced in it
        // (embeds, slots...) are checked in the content as it will be stored: they must have been
        // signed by the server.
        $value = app(UploadPathGuard::class)->ensureFieldValueIsTrusted(
            $field,
            $attribute,
            $this->normalizeAndSanitizeContent($field, $value)
        );

        $text = $this->editorUploadsFormatter()->fromFront($field, $attribute, $value);
        $text = $this->editorEmbedsFormatter()->fromFront($field, $attribute, [...$value, 'text' => $text]);

        return $text;
    }

    /**
     * @param  SharpFormEditorField  $field
     */
    protected function normalizeAndSanitizeContent(SharpFormField $field, array $value): array
    {
        $value['text'] = $this->maybeLocalized(
            $field,
            $value['text'] ?? null,
            fn (string $content) => $this->sanitizeHtmlIfNeeded(
                $field,
                preg_replace('/\R/u', "\n", $this->normalizeText($content))
            )
        );

        if (! isset($value['embeds'])) {
            return $value;
        }

        $value['embeds'] = (array) $value['embeds'];

        foreach ($value['embeds'] as $embedKey => $embedsData) {
            $slotField = $field->embeds()->get($embedKey)?->getBuiltFields()->get('slot');

            if (! $slotField || (! is_array($embedsData) && ! is_object($embedsData))) {
                continue;
            }

            $value['embeds'][$embedKey] = collect((array) $embedsData)
                ->map(function ($embedData) use ($field, $slotField) {
                    if (is_array($embedData) && is_string($embedData['slot'] ?? null)) {
                        $embedData['slot'] = $this->sanitizeHtmlIfNeeded(
                            $slotField instanceof SharpFormEditorField ? $slotField : $field,
                            $this->normalizeText($embedData['slot'])
                        );
                    }

                    return $embedData;
                })
                ->all();
        }

        return $value;
    }

    /**
     * @param  SharpFormEditorField  $field
     */
    public function afterUpdate(SharpFormField $field, string $attribute, mixed $value): array|string|null
    {
        $text = $value;
        $text = $this->editorUploadsFormatter()->afterUpdate($field, $attribute, $text);
        $text = $this->editorEmbedsFormatter()->afterUpdate($field, $attribute, $text);

        return $text;
    }

    protected function editorUploadsFormatter(): EditorUploadsFormatter
    {
        return (new EditorUploadsFormatter())
            ->setDataLocalizations($this->dataLocalizations ?? [])
            ->setInstanceId($this->instanceId);
    }

    protected function editorEmbedsFormatter(): EditorEmbedsFormatter
    {
        return (new EditorEmbedsFormatter())
            ->setDataLocalizations($this->dataLocalizations ?? [])
            ->setInstanceId($this->instanceId);
    }
}
