<?php

use Code16\Sharp\Show\Fields\Formatters\TextFormatter;
use Code16\Sharp\Show\Fields\SharpShowTextField;
use Code16\Sharp\Tests\Unit\Form\Fields\Formatters\Fixtures\EditorFormatterTestEmbed;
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
    $formatter = new TextFormatter();
    $field = SharpShowTextField::make('md');
    $value = Str::random()."\n\n".Str::random();

    $this->assertEquals(
        [
            'text' => $value,
        ],
        $formatter->toFront($field, $value),
    );
});

it('allows to format a text with uploads to front', function () {
    $this->freezeTime(function (Carbon $time) {
        $formatter = new TextFormatter();
        $field = SharpShowTextField::make('md');

        $image = UploadedFile::fake()->image('test.jpg', 600, 600);
        $image->storeAs('data/Posts/1', 'image.jpg', ['disk' => 'local']);
        $file = UploadedFile::fake()->create('doc.pdf');
        $file->storeAs('data/Posts/1', 'doc.pdf', ['disk' => 'local']);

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

        $this->fakeBreadcrumbWithUrl('/sharp/root/s-list/person/s-show/person/1');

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
                                'current_page_url' => url('/sharp/root/s-list/person/s-show/person/1'),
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
                '1' => [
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
                                'current_page_url' => url('/sharp/root/s-list/person/s-show/person/1'),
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

it('allows to format embeds with uploads to front', function () {
    $formatter = (new TextFormatter());
    $field = SharpShowTextField::make('md')
        ->allowEmbeds([EditorFormatterTestEmbed::class]);

    expect($formatter->toFront($field, <<<'HTML'
        <x-embed>My <em>contentful</em> content</x-embed>
        HTML
    ))->toEqual([
        'text' => <<<'HTML'
            <x-embed data-key="0"></x-embed>
            HTML,
        'embeds' => [
            (new EditorFormatterTestEmbed())->key() => (object) [
                '0' => [
                    'slot' => 'My <em>contentful</em> content',
                    'visual' => null,
                    'check' => null,
                    'nullable' => null,
                    '_html' => '<img src=""> My <em>contentful</em> content',
                ],
            ],
        ],
    ]);
});
