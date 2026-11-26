<?php

use App\Filament\Resources\Issues\Pages\ListIssues;
use App\Filament\Resources\Projects\Pages\CreateProject;
use App\Filament\Resources\Projects\Pages\EditProject;
use App\Filament\Resources\Projects\Pages\ViewProject;
use App\Jobs\FetchProjectFavicon;
use App\Models\Project;
use App\Models\ProjectFavicon;
use App\Models\User;
use App\Support\Favicons\FaviconFetcher;
use App\Support\Favicons\PublicHostResolver;
use Database\Factories\ProjectFaviconFactory;
use Filament\Facades\Filament;
use Filament\GlobalSearch\GlobalSearchResult;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->create());

    Http::preventStrayRequests();

    // DNS is out of the tests' hands: example.com hosts are public, every
    // other name does not resolve. Address checks stay the real ones.
    app()->instance(PublicHostResolver::class, new class extends PublicHostResolver
    {
        protected function lookup(string $host): array
        {
            return str_ends_with($host, 'example.com') ? ['93.184.216.34'] : [];
        }
    });
});

function png(): string
{
    return base64_decode(ProjectFaviconFactory::PNG);
}

test('the favicon is the icon named by the first domain that has a working one', function () {
    Http::fake([
        'https://down.example.com' => Http::response('', 500),
        'https://down.example.com/favicon.ico' => Http::response('', 404),
        'https://shop.example.com/store' => Http::response('<html><head><link rel="shortcut icon" href="/assets/icon.png"></head></html>'),
        'https://shop.example.com/assets/icon.png' => Http::response(png()),
    ]);

    $favicon = app(FaviconFetcher::class)->fetch(['down.example.com', 'https://shop.example.com/store']);

    expect($favicon?->sourceUrl)->toBe('https://shop.example.com/assets/icon.png')
        ->and($favicon?->mimeType)->toBe('image/png')
        ->and($favicon?->content)->toBe(png());
});

test('the favicon falls back to favicon.ico when the page names no icon', function () {
    Http::fake([
        'https://shop.example.com' => Http::response('<html><head><title>Shop</title></head></html>'),
        'https://shop.example.com/favicon.ico' => Http::response(png()),
    ]);

    expect(app(FaviconFetcher::class)->fetch(['shop.example.com'])?->sourceUrl)->toBe('https://shop.example.com/favicon.ico');
});

test('a response that is not an image is not used as a favicon', function () {
    Http::fake([
        'https://shop.example.com' => Http::response('', 404),
        'https://shop.example.com/favicon.ico' => Http::response('<html><body>Not found</body></html>'),
    ]);

    expect(app(FaviconFetcher::class)->fetch(['shop.example.com']))->toBeNull();
});

test('an image over the size limit is not used as a favicon', function () {
    Http::fake([
        'https://shop.example.com' => Http::response('', 404),
        'https://shop.example.com/favicon.ico' => Http::response(png().str_repeat('0', FaviconFetcher::MAX_BYTES)),
    ]);

    expect(app(FaviconFetcher::class)->fetch(['shop.example.com']))->toBeNull();
});

test('internal and private addresses are never fetched', function (string $domain) {
    Http::fake();

    expect(app(FaviconFetcher::class)->fetch([$domain]))->toBeNull();

    Http::assertNothingSent();
})->with([
    'localhost' => ['localhost'],
    'loopback' => ['127.0.0.1'],
    'private 10.x' => ['http://10.0.0.5'],
    'private 192.168.x' => ['192.168.1.10'],
    'link local' => ['169.254.169.254'],
    'ipv6 loopback' => ['http://[::1]'],
    'a name that does not resolve' => ['intranet.corp'],
]);

test('a redirect to a private address is not followed', function () {
    Http::fake([
        'https://shop.example.com' => Http::response('', 302, ['Location' => 'http://127.0.0.1/admin']),
        'https://shop.example.com/favicon.ico' => Http::response('', 302, ['Location' => 'http://192.168.1.10/favicon.ico']),
    ]);

    expect(app(FaviconFetcher::class)->fetch(['shop.example.com']))->toBeNull();

    Http::assertNotSent(fn (Request $request): bool => ! str_starts_with($request->url(), 'https://shop.example.com'));
});

test('fetching stores the favicon and replaces the one a project had', function () {
    $project = Project::factory()->create(['domains' => null]);
    ProjectFavicon::factory()->for($project)->create(['mime_type' => 'image/gif', 'source_url' => 'https://old.example.com/favicon.ico']);
    $project->forceFill(['domains' => ['shop.example.com']])->saveQuietly();

    Http::fake([
        'https://shop.example.com' => Http::response('', 404),
        'https://shop.example.com/favicon.ico' => Http::response(png()),
    ]);

    FetchProjectFavicon::dispatchSync($project->id);

    $favicon = ProjectFavicon::query()->sole();

    expect($favicon->project_id)->toBe($project->id)
        ->and($favicon->mime_type)->toBe('image/png')
        ->and($favicon->source_url)->toBe('https://shop.example.com/favicon.ico')
        ->and($favicon->image())->toBe(png());
});

test('a project whose domains have no working favicon ends up without one', function () {
    $project = Project::factory()->create();
    ProjectFavicon::factory()->for($project)->create();
    $project->forceFill(['domains' => ['shop.example.com']])->saveQuietly();

    Http::fake([
        'https://shop.example.com' => Http::response('', 404),
        'https://shop.example.com/favicon.ico' => Http::response('', 404),
    ]);

    FetchProjectFavicon::dispatchSync($project->id);

    expect(ProjectFavicon::query()->count())->toBe(0);
});

test('saving a project with domains queues a favicon fetch', function () {
    Queue::fake([FetchProjectFavicon::class]);

    Livewire::test(CreateProject::class)
        ->fillForm(['name' => 'Storefront', 'platform' => 'php', 'domains' => ['shop.example.com']])
        ->call('create')
        ->assertHasNoFormErrors();

    Queue::assertPushed(FetchProjectFavicon::class, fn (FetchProjectFavicon $job): bool => $job->projectId === Project::query()->sole()->id);
});

test('changing a project\'s domains queues a favicon fetch, other edits do not', function () {
    $project = Project::factory()->create();

    Queue::fake([FetchProjectFavicon::class]);

    Livewire::test(EditProject::class, ['record' => $project->getRouteKey()])
        ->fillForm(['name' => 'Renamed'])
        ->call('save')
        ->assertHasNoFormErrors();

    Queue::assertNotPushed(FetchProjectFavicon::class);

    Livewire::test(EditProject::class, ['record' => $project->getRouteKey()])
        ->fillForm(['domains' => ['shop.example.com']])
        ->call('save')
        ->assertHasNoFormErrors();

    Queue::assertPushed(FetchProjectFavicon::class, 1);
});

test('the favicon can be fetched again from the project page', function () {
    $project = Project::factory()->create();
    $project->forceFill(['domains' => ['shop.example.com']])->saveQuietly();

    Queue::fake([FetchProjectFavicon::class]);

    Livewire::test(ViewProject::class, ['record' => $project->getRouteKey()])->callAction('refreshFavicon');

    Queue::assertPushed(FetchProjectFavicon::class, fn (FetchProjectFavicon $job): bool => $job->projectId === $project->id);
});

test('a stored favicon is served as an image that browsers may cache', function () {
    $favicon = ProjectFavicon::factory()->create();

    $response = $this->get($favicon->url())->assertOk();

    expect($response->getContent())->toBe(png())
        ->and($response->headers->get('Content-Type'))->toBe('image/png')
        ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($response->headers->get('Cache-Control'))->toContain('max-age=31536000');
});

test('a project without a favicon has none to serve', function () {
    $project = Project::factory()->create();

    $this->get(route('filament.admin.projects.favicon', $project))->assertNotFound();
});

test('guests cannot load project favicons', function () {
    $favicon = ProjectFavicon::factory()->create();

    auth()->logout();

    $this->get($favicon->url())->assertRedirect('/login');
});

test('the project dropdown shows each favicon, or the first letter where there is none', function () {
    $withIcon = Project::factory()->create(['name' => 'Storefront']);
    $favicon = ProjectFavicon::factory()->for($withIcon)->create();
    $withoutIcon = Project::factory()->create(['name' => 'Backoffice']);

    $options = Livewire::test(ListIssues::class)->instance()->projectOptions();

    expect($options[$withIcon->id])->toContain('src="'.e($favicon->url()).'"')->toContain('Storefront')
        ->and($options[$withoutIcon->id])->not->toContain('<img')->toContain('>B</span>')->toContain('Backoffice');
});

test('the project dropdown search matches project names', function () {
    $match = Project::factory()->create(['name' => 'Storefront']);
    Project::factory()->create(['name' => 'Backoffice']);

    expect(array_keys(Livewire::test(ListIssues::class)->instance()->projectOptions('front')))->toBe([$match->id]);
});

test('global search results show each project with its favicon, or its first letter', function () {
    $withIcon = Project::factory()->create(['name' => 'Storefront shop']);
    $favicon = ProjectFavicon::factory()->for($withIcon)->create();
    Project::factory()->create(['name' => 'Storefront admin']);

    $titles = Filament::getGlobalSearchProvider()->getResults('Storefront')->getCategories()['projects']
        ->map(fn (GlobalSearchResult $result): string => (string) $result->title->toHtml());

    expect($titles->first(fn (string $title): bool => str_contains($title, 'Storefront shop')))->toContain('src="'.e($favicon->url()).'"')
        ->and($titles->first(fn (string $title): bool => str_contains($title, 'Storefront admin')))->toContain('>S</span>')->not->toContain('<img');
});
