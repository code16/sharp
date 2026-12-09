<?php

use Code16\Sharp\Auth\SharpEntityPolicy;
use Code16\Sharp\Form\Eloquent\Uploads\SharpUploadModel;
use Code16\Sharp\Form\Eloquent\Uploads\Transformers\SharpUploadModelFormAttributeTransformer;
use Code16\Sharp\Show\Fields\SharpShowFileField;
use Code16\Sharp\Show\Layout\ShowLayout;
use Code16\Sharp\Show\Layout\ShowLayoutColumn;
use Code16\Sharp\Show\Layout\ShowLayoutSection;
use Code16\Sharp\Tests\Fixtures\Entities\PersonEntity;
use Code16\Sharp\Tests\Fixtures\Entities\SinglePersonEntity;
use Code16\Sharp\Tests\Fixtures\Sharp\PersonShow;
use Code16\Sharp\Utils\Entities\SharpEntityManager;
use Code16\Sharp\Utils\Fields\FieldsContainer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Storage::fake('local');
    sharp()->config()->declareEntity(PersonEntity::class);
    login();
});

it('allows to download a file from a form field', function () {
    $file = UploadedFile::fake()->image('test.jpg', 600, 600);
    $file->storeAs('/files', 'test.jpg', ['disk' => 'local']);

    $this
        ->get(
            URL::temporarySignedRoute('code16.sharp.download.show', now()->addMinutes(120), [
                'entityKey' => 'person',
                'instanceId' => 1,
                'disk' => 'local',
                'path' => '/files/test.jpg',
            ]),
        )
        ->assertOk()
        ->assertStreamedContent(Storage::disk('local')->get('files/test.jpg'))
        ->assertHeader('Content-Disposition', 'attachment; filename=test.jpg');
});

it('allows to download a file from a show field', function () {
    $file = UploadedFile::fake()->image('test.jpg', 600, 600);
    $file->storeAs('/files', 'test.jpg', ['disk' => 'local']);

    $this
        ->get(
            URL::temporarySignedRoute('code16.sharp.download.show', now()->addMinutes(120), [
                'entityKey' => 'person',
                'instanceId' => 1,
                'disk' => 'local',
                'path' => '/files/test.jpg',
            ]),
        )
        ->assertOk()
        ->assertStreamedContent(Storage::disk('local')->get('files/test.jpg'))
        ->assertHeader('Content-Disposition', 'attachment; filename=test.jpg');
});

it('returns a 404 for a missing file', function () {
    $this
        ->get(
            URL::temporarySignedRoute('code16.sharp.download.show', now()->addMinutes(120), [
                'entityKey' => 'person',
                'instanceId' => 1,
                'disk' => 'local',
                'path' => '/files/unknown.jpg',
            ]),
        )
        ->assertNotFound();
});

it('returns a 401 for an invalid signature', function () {
    $this
        ->get(
            route('code16.sharp.download.show', [
                'entityKey' => 'person',
                'instanceId' => 1,
                'disk' => 'local',
                'path' => '/files/test.jpg',
            ]),
        )
        ->assertStatus(401);
});

it('does not allow to download a file without authorization', function () {
    app(SharpEntityManager::class)
        ->entityFor('person')
        ->setProhibitedActions(['view']);

    $this
        ->get(
            URL::temporarySignedRoute('code16.sharp.download.show', now()->addMinutes(120), [
                'entityKey' => 'person',
                'instanceId' => 1,
                'disk' => 'local',
                'path' => '/files/test.jpg',
            ]),
        )
        ->assertForbidden();
});

it('allows to download a file of an allowed disk', function () {
    sharp()->config()->configureDownloads(['local']);

    $file = UploadedFile::fake()->image('test.jpg', 600, 600);
    $file->storeAs('/files', 'test.jpg', ['disk' => 'local']);

    $this
        ->get(
            URL::temporarySignedRoute('code16.sharp.download.show', now()->addMinutes(120), [
                'entityKey' => 'person',
                'instanceId' => 1,
                'disk' => 'local',
                'path' => '/files/test.jpg',
            ]),
        )
        ->assertOk();
});

it('does not allow to download a file of a not allowed disk', function () {
    sharp()->config()->configureDownloads(['s3']);

    $file = UploadedFile::fake()->image('test.jpg', 600, 600);
    $file->storeAs('/files', 'test.jpg', ['disk' => 'local']);

    $this
        ->get(
            URL::temporarySignedRoute('code16.sharp.download.show', now()->addMinutes(120), [
                'entityKey' => 'person',
                'instanceId' => 1,
                'disk' => 'local',
                'path' => '/files/test.jpg',
            ]),
        )
        ->assertForbidden();
});

it('keeps the breadcrumb of the page the download URL was generated from', function () {
    sharp()->config()->declareEntity(SinglePersonEntity::class);

    $file = UploadedFile::fake()->image('test.jpg', 600, 600);
    $file->storeAs('/files', 'test.jpg', ['disk' => 'local']);

    // A person is only viewable from a single-person show
    app(SharpEntityManager::class)
        ->entityFor('person')
        ->setPolicy(new class() extends SharpEntityPolicy
        {
            public function view($user, $instanceId): bool
            {
                return sharp()->context()->breadcrumb()->previousShowSegment(SinglePersonEntity::class) !== null;
            }
        });

    fakeShowFor('person', new class() extends PersonShow
    {
        public function buildShowFields(FieldsContainer $showFields): void
        {
            $showFields->addField(SharpShowFileField::make('file'));
        }

        public function buildShowLayout(ShowLayout $showLayout): void
        {
            $showLayout->addSection(fn (ShowLayoutSection $section) => $section
                ->addColumn(6, fn (ShowLayoutColumn $column) => $column->withField('file'))
            );
        }

        public function find($id): array
        {
            return [
                'file' => (new SharpUploadModelFormAttributeTransformer(withThumbnails: false))
                    ->apply(null, (object) [
                        'file' => new SharpUploadModel([
                            'file_name' => 'files/test.jpg',
                            'disk' => 'local',
                            'mime_type' => 'image/jpeg',
                        ]),
                    ], 'file'),
            ];
        }
    });

    $downloadUrl = null;

    $this->get('/sharp/root/s-show/single-person/s-show/person/1')
        ->assertOk()
        ->assertInertia(function (Assert $page) use (&$downloadUrl) {
            $downloadUrl = $page->toArray()['props']['show']['data']['file']['download_url'];
        });

    $this->get($downloadUrl)
        ->assertOk()
        ->assertStreamedContent(Storage::disk('local')->get('files/test.jpg'));

});

it('does not allow to tamper with the breadcrumb of a download URL', function () {
    sharp()->config()->declareEntity(SinglePersonEntity::class);

    $file = UploadedFile::fake()->image('test.jpg', 600, 600);
    $file->storeAs('/files', 'test.jpg', ['disk' => 'local']);

    $url = URL::temporarySignedRoute('code16.sharp.download.show', now()->addMinutes(120), [
        'entityKey' => 'person',
        'instanceId' => 1,
        'disk' => 'local',
        'path' => '/files/test.jpg',
        'current_page_url' => url('/sharp/root/s-list/person/s-show/person/1'),
    ]);

    $this
        ->get(str_replace(
            urlencode('/sharp/root/s-list/person/s-show/person/1'),
            urlencode('/sharp/root/s-show/single-person/s-show/person/1'),
            $url,
        ))
        ->assertStatus(401);
});
