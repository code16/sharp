<?php

use Code16\Sharp\Exceptions\Form\SharpFormFieldDataException;
use Code16\Sharp\Form\Fields\Editor\Uploads\SharpFormEditorUpload;
use Code16\Sharp\Form\Fields\Formatters\EditorFormatter;
use Code16\Sharp\Form\Fields\SharpFormEditorField;
use Code16\Sharp\Tests\Unit\Form\Fields\Formatters\Fixtures\EditorFormatterTestEmbed;
use Code16\Sharp\Tests\Unit\Form\Fields\Formatters\Fixtures\EditorFormatterTestEmbedWithEditorSlot;
use Code16\Sharp\Tests\Unit\Utils\FakesBreadcrumb;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(FakesBreadcrumb::class);

beforeEach(function () {
    Storage::fake('local');
    Storage::fake('public');
});

it('allows to format a text value to front', function () {
    $formatter = new EditorFormatter();
    $field = SharpFormEditorField::make('md');
    $value = Str::random()."\n\n".Str::random();

    $this->assertEquals(
        [
            'text' => $value,
        ],
        $formatter->toFront($field, $value),
    );
});

it('allows to format a text value to front as object when localized', function () {
    $formatter = (new EditorFormatter())->setDataLocalizations(['fr', 'en']);
    $field = SharpFormEditorField::make('md')->setLocalized();

    expect($formatter->toFront($field, ['en' => 'test']))->and($formatter->toFront($field, (object) ['en' => 'test']))->toEqual([
        'text' => [
            'fr' => null,
            'en' => 'test',
        ],
    ]);
    expect($formatter->toFront($field, (object) ['en' => 'test']))->toEqual([
        'text' => [
            'fr' => null,
            'en' => 'test',
        ],
    ]);
    expect($formatter->toFront($field, collect(['en' => 'test'])))->toEqual([
        'text' => [
            'fr' => null,
            'en' => 'test',
        ],
    ]);
});

it('throws if localized value is invalid to front', function () {
    expect(fn () => (new EditorFormatter())
        ->toFront(SharpFormEditorField::make('text')->setLocalized(), 'test')
    )->toThrow(SharpFormFieldDataException::class);

    expect(fn () => (new EditorFormatter())
        ->toFront(SharpFormEditorField::make('text'), ['en' => 'test'])
    )->toThrow(SharpFormFieldDataException::class);
});

it('allows to format a text value from front', function () {
    $value = Str::random();

    $this->assertEquals(
        $value,
        (new EditorFormatter())->fromFront(
            SharpFormEditorField::make('md'),
            'attribute',
            ['text' => $value],
        ),
    );
});

it('adds missing locales when formatting a localized text value from front in an editor field', function () {
    $value = Str::random();

    expect(
        (new EditorFormatter())
            ->setDataLocalizations(['fr', 'en', 'es'])
            ->fromFront(
                SharpFormEditorField::make('text')->setLocalized(),
                'attribute',
                ['text' => ['fr' => $value]],
            )
    )
        ->toEqual(['fr' => $value, 'en' => null, 'es' => null]);
});

// edge case : we can't safely convert a string to a localized array so we pass the string through
it('returns a string when formatting a string text value from front in a localized editor field', function () {
    $value = Str::random();

    expect(
        (new EditorFormatter())
            ->setDataLocalizations(['fr', 'en', 'es'])
            ->fromFront(
                SharpFormEditorField::make('md')->setLocalized(),
                'attribute',
                ['text' => $value],
            )
    )
        ->toEqual($value);
});

it('returns null when formatting a null localized text value from front in a localized editor field', function () {
    expect(
        (new EditorFormatter())
            ->setDataLocalizations(['fr', 'en', 'es'])
            ->fromFront(
                SharpFormEditorField::make('md')->setLocalized(),
                'attribute',
                null,
            )
    )
        ->toBeNull();
});

it('allows to format a text with uploads to front', function () {
    $this->freezeTime(function (Carbon $time) {
        $formatter = new EditorFormatter();
        $field = SharpFormEditorField::make('md')
            ->allowUploads(SharpFormEditorUpload::make());

        UploadedFile::fake()->image('test.jpg', 600, 600)
            ->storeAs('data/Posts/1', 'image.jpg', ['disk' => 'local']);
        UploadedFile::fake()->create('doc.pdf')
            ->storeAs('data/Posts/1', 'doc.pdf', ['disk' => 'local']);

        $value = sprintf('<x-sharp-image file="%s" legend="Legendary"></x-sharp-image><x-sharp-file file="%s"></x-sharp-file>',
            e(json_encode([
                'file_name' => 'data/Posts/1/image.jpg',
                'size' => 120,
                'mime_type' => 'image/jpeg',
                'disk' => 'local',
                'width' => 600,
                'height' => 600,
            ])),
            e(json_encode([
                'file_name' => 'data/Posts/1/doc.pdf',
                'size' => 120,
                'mime_type' => 'application/pdf',
                'disk' => 'local',
            ]))
        );

        $this->fakeBreadcrumbWithUrl('/sharp/root/s-list/person/s-show/person/1/s-form/person/1');

        expect($formatter->toFront($field, $value))->toEqual([
            'text' => '<x-sharp-image data-key="0"></x-sharp-image><x-sharp-file data-key="1"></x-sharp-file>',
            'uploads' => (object) [
                '0' => [
                    'file' => [
                        'name' => 'image.jpg',
                        'path' => 'data/Posts/1/image.jpg',
                        'disk' => 'local',
                        'path_signature' => uploadPathSignature('local', 'data/Posts/1/image.jpg'),
                        'thumbnail' => sprintf(
                            '/storage/thumbnails/data/Posts/1/200-200_q-90/image.jpg?%s',
                            Storage::disk('public')->lastModified('/thumbnails/data/Posts/1/200-200_q-90/image.jpg')
                        ),
                        'large_thumbnail' => URL::temporarySignedRoute(
                            'code16.sharp.api.form.upload.thumbnail.show',
                            $time->copy()->addMinutes(config('session.lifetime')),
                            [
                                'entityKey' => 'person',
                                'instanceId' => '1',
                                'disk' => 'local',
                                'path' => 'data/Posts/1/image.jpg',
                                'width' => 1200,
                                'height' => 1000,
                            ]
                        ),
                        'playable_preview_url' => null,
                        'download_url' => URL::temporarySignedRoute(
                            'code16.sharp.download.show',
                            $time->copy()->addMinutes(config('session.lifetime')),
                            [
                                'entityKey' => 'person',
                                'instanceId' => '1',
                                'disk' => 'local',
                                'path' => 'data/Posts/1/image.jpg',
                                'current_page_url' => url('/sharp/root/s-list/person/s-show/person/1/s-form/person/1'),
                            ]
                        ),
                        'size' => 120,
                        'mime_type' => 'image/jpeg',
                        'filters' => null,
                        'id' => null,
                        'width' => 600,
                        'height' => 600,
                    ],
                    'legend' => 'Legendary',
                    '_locale' => null,
                ],
                [
                    'file' => [
                        'name' => 'doc.pdf',
                        'path' => 'data/Posts/1/doc.pdf',
                        'disk' => 'local',
                        'path_signature' => uploadPathSignature('local', 'data/Posts/1/doc.pdf'),
                        'thumbnail' => null,
                        'large_thumbnail' => null,
                        'playable_preview_url' => null,
                        'download_url' => URL::temporarySignedRoute(
                            'code16.sharp.download.show',
                            $time->copy()->addMinutes(config('session.lifetime')),
                            [
                                'entityKey' => 'person',
                                'instanceId' => '1',
                                'disk' => 'local',
                                'path' => 'data/Posts/1/doc.pdf',
                                'current_page_url' => url('/sharp/root/s-list/person/s-show/person/1/s-form/person/1'),
                            ]
                        ),
                        'size' => 120,
                        'mime_type' => 'application/pdf',
                        'filters' => null,
                        'id' => null,
                        'width' => null,
                        'height' => null,
                    ],
                    'legend' => null,
                    '_locale' => null,
                ],
            ],
        ]);
    });
});

it('allows to format text with uploads from front', function () {
    $formatter = (new EditorFormatter())->setInstanceId(1);
    $field = SharpFormEditorField::make('md')
        ->allowUploads(SharpFormEditorUpload::make()->setStorageBasePath('data/Posts/{id}'));

    UploadedFile::fake()->image('uploaded.jpg', 600, 600)
        ->storeAs('/tmp', 'uploaded.jpg', ['disk' => 'local']);

    expect($formatter->fromFront($field, 'attribute', [
        'text' => <<<'HTML'
            <x-sharp-image data-key="0"></x-sharp-image>
            <x-sharp-image data-key="1"></x-sharp-image>
            <x-sharp-file data-key="2"></x-sharp-file>
            HTML,
        'uploads' => [
            [
                'file' => [
                    'name' => 'uploaded.jpg',
                    'uploaded' => true,
                ],
                'legend' => 'Legendary',
            ],
            [
                'file' => [
                    'name' => 'transformed.jpg',
                    'path' => 'data/Posts/1/transformed.jpg',
                    'path_signature' => uploadPathSignature('local', 'data/Posts/1/transformed.jpg'),
                    'mime_type' => 'image/jpeg',
                    'disk' => 'local',
                    'size' => 120,
                    'filters' => ['rotate' => ['angle' => 90]],
                    'transformed' => true,
                ],
            ],
            [
                'file' => [
                    'name' => 'doc.pdf',
                    'path' => 'data/Posts/1/doc.pdf',
                    'path_signature' => uploadPathSignature('local', 'data/Posts/1/doc.pdf'),
                    'mime_type' => 'application/pdf',
                    'disk' => 'local',
                    'size' => 120,
                ],
            ],
        ],
    ]))->toEqual(sprintf(<<<'HTML'
        <x-sharp-image file="%s" legend="Legendary"></x-sharp-image>
        <x-sharp-image file="%s"></x-sharp-image>
        <x-sharp-file file="%s"></x-sharp-file>
        HTML,
        e(json_encode([
            'file_name' => 'data/Posts/1/uploaded.jpg',
            'size' => 6467,
            'mime_type' => 'image/jpeg',
            'disk' => 'local',
            'width' => 600,
            'height' => 600,
        ])),
        e(json_encode([
            'file_name' => 'data/Posts/1/transformed.jpg',
            'size' => 120,
            'mime_type' => 'image/jpeg',
            'disk' => 'local',
            'filters' => ['rotate' => ['angle' => 90]],
        ])),
        e(json_encode([
            'file_name' => 'data/Posts/1/doc.pdf',
            'size' => 120,
            'mime_type' => 'application/pdf',
            'disk' => 'local',
        ]))
    ));
});

it('allows to format embeds with uploads to front', function () {
    $this->freezeTime(function (Carbon $time) {
        $formatter = (new EditorFormatter())->setInstanceId(1);
        $field = SharpFormEditorField::make('md')
            ->allowEmbeds([EditorFormatterTestEmbed::class]);

        $image = UploadedFile::fake()->image('test.jpg', 600, 600);
        $image->storeAs('data/Posts/1', 'image.jpg', ['disk' => 'local']);

        $value = sprintf(<<<'HTML'
        <x-embed visual="%s">My <em>contentful</em> content</x-embed>
        HTML,
            e(json_encode([
                'file_name' => 'data/Posts/1/image.jpg',
                'size' => 120,
                'mime_type' => 'image/jpeg',
                'disk' => 'local',
                'width' => 600,
                'height' => 600,
            ]))
        );

        $this->fakeBreadcrumbWithUrl('/sharp/root/s-list/person/s-show/person/1/s-form/person/1');

        $data = $formatter->toFront($field, $value);
        $thumbnail = sprintf(
            '/storage/thumbnails/data/Posts/1/200-200_q-90/image.jpg?%s',
            Storage::disk('public')->lastModified('/thumbnails/data/Posts/1/200-200_q-90/image.jpg')
        );

        expect($data)->toEqual([
            'text' => <<<'HTML'
            <x-embed data-key="0"></x-embed>
            HTML,
            'embeds' => [
                (new EditorFormatterTestEmbed())->key() => (object) [
                    '0' => [
                        'slot' => 'My <em>contentful</em> content',
                        'visual' => [
                            'name' => 'image.jpg',
                            'path' => 'data/Posts/1/image.jpg',
                            'disk' => 'local',
                            'path_signature' => uploadPathSignature('local', 'data/Posts/1/image.jpg'),
                            'thumbnail' => $thumbnail,
                            'large_thumbnail' => URL::temporarySignedRoute(
                                'code16.sharp.api.form.upload.thumbnail.show',
                                $time->copy()->addMinutes(config('session.lifetime')),
                                [
                                    'entityKey' => 'person',
                                    'instanceId' => '1',
                                    'disk' => 'local',
                                    'path' => 'data/Posts/1/image.jpg',
                                    'width' => 1200,
                                    'height' => 1000,
                                ]
                            ),
                            'playable_preview_url' => null,
                            'download_url' => URL::temporarySignedRoute(
                                'code16.sharp.download.show',
                                $time->copy()->addMinutes(config('session.lifetime')),
                                [
                                    'entityKey' => 'person',
                                    'instanceId' => '1',
                                    'disk' => 'local',
                                    'path' => 'data/Posts/1/image.jpg',
                                    'current_page_url' => url('/sharp/root/s-list/person/s-show/person/1/s-form/person/1'),
                                ]
                            ),
                            'size' => 120,
                            'mime_type' => 'image/jpeg',
                            'filters' => null,
                            'id' => null,
                            'width' => 600,
                            'height' => 600,
                        ],
                        'check' => null,
                        'nullable' => null,
                        '_html' => sprintf('<img src="%s"> My <em>contentful</em> content',
                            $thumbnail,
                        ),
                    ],
                ],
            ],
        ]);
    });
});

it('allows to format embeds with uploads from front', function () {
    $formatter = (new EditorFormatter())->setInstanceId(1);
    $field = SharpFormEditorField::make('md')
        ->allowEmbeds([EditorFormatterTestEmbed::class]);

    expect($formatter->fromFront($field, 'attribute', [
        'text' => <<<'HTML'
            <x-embed data-key="0"></x-embed>
            HTML,
        'embeds' => [
            (new EditorFormatterTestEmbed())->key() => [
                '0' => [
                    'slot' => 'My <em>contentful</em> content',
                    'check' => true,
                    'visual' => [
                        'name' => 'image.jpg',
                        'path' => 'data/Posts/1/image.jpg',
                        'disk' => 'local',
                        'path_signature' => uploadPathSignature('local', 'data/Posts/1/image.jpg'),
                        'thumbnail' => 'thumbnail.jpg',
                        'size' => 120,
                        'mime_type' => 'image/jpeg',
                        'filters' => null,
                        'id' => null,
                    ],
                ],
            ],
        ],
    ]))->toEqual(sprintf('<x-embed check="1" visual="%s">My <em>contentful</em> content</x-embed>',
        e(json_encode([
            'file_name' => 'data/Posts/1/image.jpg',
            'size' => 120,
            'mime_type' => 'image/jpeg',
            'disk' => 'local',
        ]))
    ));
});

it('allows to format embeds with false/null values from front', function () {
    $formatter = (new EditorFormatter())->setInstanceId(1);
    $field = SharpFormEditorField::make('md')
        ->allowEmbeds([EditorFormatterTestEmbed::class]);

    expect($formatter->fromFront($field, 'attribute', [
        'text' => <<<'HTML'
            <x-embed data-key="0"></x-embed>
            HTML,
        'embeds' => [
            (new EditorFormatterTestEmbed())->key() => [
                '0' => [
                    'check' => false,
                    'nullable' => null,
                ],
            ],
        ],
    ]))->toEqual('<x-embed></x-embed>');
});

it('allows to format a unicode text value from front', function () {
    // This test was created to demonstrate preg_replace failure
    // without the unicode modifier
    $value = '<p>ąężółść</p>';

    $this->assertEquals(
        $value,
        (new EditorFormatter())->fromFront(
            SharpFormEditorField::make('md'),
            'attribute',
            ['text' => $value],
        ),
    );
});

it('trims leading and trailing line breaks from front in a field without paragraphs', function (string $value, string $expected) {
    expect(
        (new EditorFormatter())->fromFront(
            SharpFormEditorField::make('md')->setWithoutParagraphs(),
            'attribute',
            ['text' => $value],
        )
    )->toEqual($expected);
})->with([
    'trailing breaks' => ['Some text<br><br>', 'Some text'],
    'trailing break and non-breaking space' => ["Some text<br>&nbsp;\n", 'Some text'],
    'leading breaks' => ['<br> <br>Some text', 'Some text'],
    'breaks inside marks' => ['<em><br>Some text<br><br></em>', '<em>Some text</em>'],
    'inner breaks are kept' => ['Some<br><br>text', 'Some<br /><br />text'],
    'self-closing breaks' => ['Some text<br /><br/>', 'Some text'],
    'paragraphs sent by the editor' => ['<p>Some <em>text</em><br></p>', 'Some <em>text</em>'],
    'empty editor' => ['<p></p>', ''],
]);

it('trims trailing empty paragraphs from front in a field with paragraphs', function (string $value, string $expected) {
    expect(
        (new EditorFormatter())->fromFront(
            SharpFormEditorField::make('md'),
            'attribute',
            ['text' => $value],
        )
    )->toEqual($expected);
})->with([
    'trailing empty paragraphs' => ['<p>Some text</p><p></p><p> </p>', '<p>Some text</p>'],
    'empty editor' => ['<p></p>', ''],
    'before footnotes' => [
        '<p>Some text</p><p></p><ol class="footnotes"><li>Note</li></ol>',
        '<p>Some text</p><ol class="footnotes"><li>Note</li></ol>',
    ],
    'inner empty paragraphs and line breaks are kept' => [
        '<p>Some text<br><br></p><p></p><p>Other text</p>',
        '<p>Some text<br /><br /></p><p></p><p>Other text</p>',
    ],
]);

it('trims trailing empty paragraphs from front in an editor embed slot', function () {
    $field = SharpFormEditorField::make('body')
        ->allowEmbeds([EditorFormatterTestEmbedWithEditorSlot::class]);

    $result = (new EditorFormatter())->fromFront($field, 'body', [
        'text' => '<x-embed-with-editor-slot data-key="0"></x-embed-with-editor-slot>',
        'embeds' => [
            (new EditorFormatterTestEmbedWithEditorSlot())->key() => [
                '0' => ['slot' => '<p>Slot text</p><p></p>'],
            ],
        ],
    ]);

    expect($result)
        ->toContain('<p>Slot text</p>')
        ->not->toContain('<p></p>');
});

it('does not trim the content from front in an embed slot which is not an editor', function () {
    $field = SharpFormEditorField::make('body')
        ->setWithoutParagraphs()
        ->allowEmbeds([EditorFormatterTestEmbed::class]);

    $result = (new EditorFormatter())->fromFront($field, 'body', [
        'text' => '<x-embed data-key="0"></x-embed>',
        'embeds' => [
            (new EditorFormatterTestEmbed())->key() => [
                '0' => ['slot' => '<p>Slot text</p>', 'check' => false],
            ],
        ],
    ]);

    expect($result)->toContain('<p>Slot text</p>');
});

it('does not trim the content from front in a markdown field', function () {
    expect(
        (new EditorFormatter())->fromFront(
            SharpFormEditorField::make('md')->setWithoutParagraphs()->setRenderContentAsMarkdown(),
            'attribute',
            ['text' => "Some text  \n"],
        )
    )->toEqual("Some text  \n");
});

it('trims line breaks from front in each locale of a localized field without paragraphs', function () {
    expect(
        (new EditorFormatter())
            ->setDataLocalizations(['fr', 'en'])
            ->fromFront(
                SharpFormEditorField::make('md')->setWithoutParagraphs()->setLocalized(),
                'attribute',
                ['text' => ['fr' => 'Texte<br><br>', 'en' => 'Text<br>']],
            )
    )->toEqual(['fr' => 'Texte', 'en' => 'Text']);
});

it('normalizes decomposed characters from front', function () {
    // "e" followed by a combining acute accent, as macOS may produce
    expect(
        (new EditorFormatter())->fromFront(
            SharpFormEditorField::make('md'),
            'attribute',
            ['text' => "<p>Cafe\u{0301}</p>"],
        )
    )->toBe("<p>Caf\u{00E9}</p>");
});

it('normalizes decomposed characters from front in a localized editor field', function () {
    expect(
        (new EditorFormatter())
            ->setDataLocalizations(['fr', 'en'])
            ->fromFront(
                SharpFormEditorField::make('md')->setLocalized(),
                'attribute',
                ['text' => ['fr' => "<p>Cafe\u{0301}</p>", 'en' => '<p>Coffee</p>']],
            )
    )->toBe(['fr' => "<p>Caf\u{00E9}</p>", 'en' => '<p>Coffee</p>']);
});

it('normalizes decomposed characters from front in an embed slot', function () {
    $field = SharpFormEditorField::make('md')
        ->allowEmbeds([EditorFormatterTestEmbed::class]);

    expect(
        (new EditorFormatter())->setInstanceId(1)->fromFront($field, 'attribute', [
            'text' => '<x-embed data-key="0"></x-embed>',
            'embeds' => [
                (new EditorFormatterTestEmbed())->key() => [
                    '0' => ['slot' => "Cafe\u{0301}"],
                ],
            ],
        ])
    )->toBe("<x-embed>Caf\u{00E9}</x-embed>");
});

it('sanitizes HTML content from front by default', function () {
    $value = <<<'HTML'
        <script>alert('XSS')</script>
        <img src="javascript:alert('XSS')" onload="alert('XSS')">
        <iframe src="javascript:alert('XSS')" onerror="alert('XSS')"></iframe>
        <iframe srcdoc="<script>alert('XSS')</script>"></iframe>
        HTML;

    $expected = <<<'HTML'

        <img>
        <iframe></iframe>
        <iframe></iframe>
        HTML;

    expect(
        (new EditorFormatter())->fromFront(
            SharpFormEditorField::make('md')
                ->allowEmbeds([EditorFormatterTestEmbed::class])
                ->allowUploads(SharpFormEditorUpload::make()),
            'attribute',
            [
                'text' => $value,
                'embeds' => [
                    (new EditorFormatterTestEmbed())->key() => [
                        '0' => [],
                    ],
                ],
                'uploads' => [
                    '0' => [
                        'file' => [],
                    ],
                ],
            ],
        )
    )->toEqual($expected);
});

it('sanitizes HTML content from front by default, keeps wanted elements', function () {
    $value = <<<'HTML'
        <x-embed data-key="0"></x-embed>
        <x-sharp-file data-key="0"></x-sharp-file>
        <div data-html-content="true"><script></script></div>
        <iframe src="/test" allow="fullscreen" allowfullscreen width="50" height="50" frameborder="0" scrolling="false"></iframe>
        HTML;

    $expected = <<<'HTML'
        <x-embed></x-embed>
        <x-sharp-file file="[]"></x-sharp-file>
        <div data-html-content="true"><script></script></div>
        <iframe src="/test" allow="fullscreen" allowfullscreen width="50" height="50" frameborder="0" scrolling="false"></iframe>
        HTML;

    expect(
        (new EditorFormatter())->fromFront(
            SharpFormEditorField::make('md')
                ->setToolbar([SharpFormEditorField::RAW_HTML])
                ->allowEmbeds([EditorFormatterTestEmbed::class])
                ->allowUploads(SharpFormEditorUpload::make()),
            'attribute',
            [
                'text' => $value,
                'embeds' => [
                    (new EditorFormatterTestEmbed())->key() => [
                        '0' => [],
                    ],
                ],
                'uploads' => [
                    '0' => [
                        'file' => [],
                    ],
                ],
            ],
        )
    )->toEqual($expected);
});

it('sanitizes embeds and uploads attributes and content', function () {
    $value = <<<'HTML'
        <x-embed data-key="0" onclick="alert(1)"><img src=x onerror=alert(1)></x-embed>
        <x-sharp-image data-key="0" onload="alert(1)"><img src=x onerror=alert(1)></x-sharp-image>
        HTML;

    $result = (new EditorFormatter())->fromFront(
        SharpFormEditorField::make('md')
            ->allowEmbeds([EditorFormatterTestEmbed::class])
            ->allowUploads(SharpFormEditorUpload::make()),
        'attribute',
        [
            'text' => $value,
            'embeds' => [
                (new EditorFormatterTestEmbed())->key() => [
                    '0' => ['check' => true],
                ],
            ],
            'uploads' => [
                '0' => ['file' => []],
            ],
        ],
    );

    expect($result)
        ->toContain('<x-embed check="1">')
        ->toContain('<x-sharp-image file="[]">')
        ->not->toContain('onclick')
        ->not->toContain('onload')
        ->not->toContain('onerror');
});

it('strips forged data-encoded-content placeholders', function (array $toolbar) {
    $value = <<<'HTML'
        <div data-encoded-content="&lt;img src=x onerror=alert(1)&gt;"></div>
        <p><div data-encoded-content="&lt;img src=x onerror=alert(1)&gt;"></div></p>
        <div data-html-content="true"><b>raw</b></div>
        HTML;

    $result = (new EditorFormatter())->fromFront(
        SharpFormEditorField::make('md')->setToolbar($toolbar),
        'attribute',
        ['text' => $value],
    );

    expect($result)
        ->not->toContain('onerror')
        ->not->toContain('data-encoded-content');
})->with([
    'with RAW_HTML' => [[SharpFormEditorField::RAW_HTML]],
    'without RAW_HTML' => [[]],
]);

it('keeps RAW_HTML content verbatim', function () {
    $value = '<div data-html-content="true"><b>raw</b><span data-encoded-content="kept"></span></div>';

    expect((new EditorFormatter())->fromFront(
        SharpFormEditorField::make('md')->setToolbar([SharpFormEditorField::RAW_HTML]),
        'attribute',
        ['text' => $value],
    ))->toEqual($value);
});

it('sanitizes data-html-content in RAW_HTML button not present', function () {
    $value = <<<'HTML'
        <div data-html-content="true"><script></script></div>
        HTML;

    $expected = <<<'HTML'
        <div></div>
        HTML;

    expect(
        (new EditorFormatter())->fromFront(
            SharpFormEditorField::make('md'),
            'attribute',
            [
                'text' => $value,
            ],
        )
    )->toEqual($expected);
});

it('does not sanitize HTML content from front when disabled', function () {
    expect(
        (new EditorFormatter())->fromFront(
            SharpFormEditorField::make('md')
                ->setSanitizeHtml(false),
            'attribute',
            [
                'text' => '<script>alert("XSS")</script>',
            ],
        )
    )->toEqual('<script>alert("XSS")</script>');
});
