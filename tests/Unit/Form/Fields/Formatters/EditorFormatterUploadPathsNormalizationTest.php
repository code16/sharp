<?php

use Code16\Sharp\Form\Fields\Formatters\EditorFormatter;
use Code16\Sharp\Form\Fields\SharpFormEditorField;
use Code16\Sharp\Tests\Unit\Form\Fields\Formatters\Fixtures\EditorFormatterTestEmbed;
use Code16\Sharp\Tests\Unit\Form\Fields\Formatters\Fixtures\EditorFormatterTestEmbedWithEditorSlot;
use Code16\Sharp\Tests\Unit\Utils\FakesBreadcrumb;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/*
 * Existing files referenced in editor content must be checked in the content as it is stored,
 * after newline normalization and HTML sanitization, which may otherwise turn content ignored
 * by the check into a valid file reference.
 */

uses(FakesBreadcrumb::class);

beforeEach(function () {
    Storage::fake('local');
});

function unsignedFileJsonWithSeparator(string $separator = ''): string
{
    return e('{"disk":"local",'.$separator.'"file_name":"private/secret.pdf"}');
}

dataset('newline_separators', [
    'form feed' => ["\f"],
    'vertical tab' => ["\x0b"],
    'next line' => ["\u{0085}"],
    'line separator' => ["\u{2028}"],
    'paragraph separator' => ["\u{2029}"],
]);

dataset('sanitizer_wrappers', [
    'abruptly closed comment' => ['<!--->', '<!-- -->'],
    'cdata section' => ['<![CDATA[ a >', ' ]]>'],
]);

it('rejects an unsigned upload attribute on an embed tag, made valid by newline normalization', function (string $separator) {
    $field = SharpFormEditorField::make('md')->allowEmbeds([EditorFormatterTestEmbed::class]);

    (new EditorFormatter())->setInstanceId(1)->fromFront($field, 'md', [
        'text' => sprintf('<x-embed data-key="0" visual="%s"></x-embed>', unsignedFileJsonWithSeparator($separator)),
        'embeds' => [
            (new EditorFormatterTestEmbed())->key() => ['0' => ['check' => false]],
        ],
    ]);
})
    ->with('newline_separators')
    ->throws(ValidationException::class);

it('rejects an unsigned file in the editor text, made valid by newline normalization', function (string $separator) {
    $field = SharpFormEditorField::make('md');

    (new EditorFormatter())->setInstanceId(1)->fromFront($field, 'md', [
        'text' => sprintf('<p><x-sharp-file file="%s"></x-sharp-file></p>', unsignedFileJsonWithSeparator($separator)),
    ]);
})
    ->with('newline_separators')
    ->throws(ValidationException::class);

it('rejects an unsigned upload attribute on an embed tag, revealed by the sanitizer', function (string $before, string $after) {
    $field = SharpFormEditorField::make('md')->allowEmbeds([EditorFormatterTestEmbed::class]);

    (new EditorFormatter())->setInstanceId(1)->fromFront($field, 'md', [
        'text' => $before.sprintf('<x-embed data-key="0" visual="%s"></x-embed>', unsignedFileJsonWithSeparator()).$after,
        'embeds' => [
            (new EditorFormatterTestEmbed())->key() => ['0' => ['check' => false]],
        ],
    ]);
})
    ->with('sanitizer_wrappers')
    ->skip(PHP_VERSION_ID < 80400, 'Before PHP 8.4, the sanitizer parses HTML like the guard does')
    ->throws(ValidationException::class);

it('rejects an unsigned file in an embed editor slot, revealed by the sanitizer', function (string $before, string $after) {
    $field = SharpFormEditorField::make('md')->allowEmbeds([EditorFormatterTestEmbedWithEditorSlot::class]);

    (new EditorFormatter())->setInstanceId(1)->fromFront($field, 'md', [
        'text' => '<x-embed-with-editor-slot data-key="0"></x-embed-with-editor-slot>',
        'embeds' => [
            (new EditorFormatterTestEmbedWithEditorSlot())->key() => [
                '0' => ['slot' => $before.sprintf('<p><x-sharp-image file="%s"></x-sharp-image></p>', unsignedFileJsonWithSeparator()).$after],
            ],
        ],
    ]);
})
    ->with('sanitizer_wrappers')
    ->skip(PHP_VERSION_ID < 80400, 'Before PHP 8.4, the sanitizer parses HTML like the guard does')
    ->throws(ValidationException::class);

it('accepts a signed upload attribute on an embed tag containing newline characters', function () {
    $field = SharpFormEditorField::make('md')->allowEmbeds([EditorFormatterTestEmbed::class]);

    $result = (new EditorFormatter())->setInstanceId(1)->fromFront($field, 'md', [
        'text' => sprintf(
            '<x-embed data-key="0" visual="%s"></x-embed>',
            e('{"disk":"local",'."\f".'"file_name":"private/secret.pdf","path_signature":"'.uploadPathSignature('local', 'private/secret.pdf').'"}')
        ),
        'embeds' => [
            (new EditorFormatterTestEmbed())->key() => ['0' => ['check' => false]],
        ],
    ]);

    expect(html_entity_decode($result))->toContain('private/secret.pdf');
});
