<?php

namespace App\Filament\Resources\Projects\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class ProjectForm
{
    /**
     * @var array<string, string>
     */
    public const PLATFORMS = [
        'php' => 'PHP / Laravel',
        'javascript' => 'JavaScript',
        'node' => 'Node.js',
        'python' => 'Python',
        'other' => 'Other',
    ];

    /**
     * Lower case, no trailing slash, no duplicates; nothing (or "*" among
     * others) means any origin.
     *
     * @param  array<int, mixed>|null  $origins
     * @return list<string>
     */
    public static function normaliseOrigins(?array $origins): array
    {
        $origins = collect($origins)
            ->filter(fn (mixed $origin): bool => is_string($origin))
            ->map(fn (string $origin): string => strtolower(rtrim(trim($origin), '/')))
            ->filter()
            ->unique()
            ->values();

        return $origins->isEmpty() || $origins->contains('*') ? ['*'] : $origins->all();
    }

    /**
     * Lower case, no trailing slash, no duplicates, order kept; null when
     * there are none.
     *
     * @param  array<int, mixed>|null  $domains
     * @return list<string>|null
     */
    public static function normaliseDomains(?array $domains): ?array
    {
        $domains = collect($domains)
            ->filter(fn (mixed $domain): bool => is_string($domain))
            ->map(fn (string $domain): string => strtolower(rtrim(trim($domain), '/')))
            ->filter()
            ->unique()
            ->values();

        return $domains->isEmpty() ? null : $domains->all();
    }

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->required()
                    ->maxLength(255)
                    ->unique(ignoreRecord: true)
                    ->autofocus(),
                Select::make('platform')
                    ->options(self::PLATFORMS)
                    ->default('php')
                    ->required()
                    ->native(false),
                TextInput::make('repository')
                    ->label('Git repository')
                    ->placeholder('owner/repository')
                    ->helperText('Optional. Used later to link issues to the code.')
                    ->maxLength(255)
                    ->dehydrateStateUsing(fn (?string $state): ?string => filled($state) ? trim($state) : null),
                TagsInput::make('allowed_origins')
                    ->label('Allowed origins')
                    ->placeholder('https://shop.example.com')
                    ->helperText('Only for JavaScript SDKs running in a browser: the sites that may send errors with this project\'s DSN. * allows any site. Wildcards such as https://*.example.com work. Server-side SDKs such as Laravel are not affected.')
                    ->default(['*'])
                    ->nestedRecursiveRules(['string', 'max:255', 'regex:/^(\*|(https?:\/\/)?[a-z0-9*]([a-z0-9*.-]*[a-z0-9*])?(:\d{1,5})?\/?)$/i'])
                    ->validationMessages(['*.regex' => 'Use * or an origin such as https://shop.example.com (no path).'])
                    ->formatStateUsing(fn (?array $state): array => blank($state) ? ['*'] : $state)
                    ->dehydrateStateUsing(fn (?array $state): array => static::normaliseOrigins($state))
                    ->columnSpanFull(),
                TagsInput::make('domains')
                    ->label('Domains')
                    ->placeholder('shop.example.com')
                    ->helperText('Optional. The sites this project runs on. Add as many as you need, as a domain or a full URL.')
                    ->nestedRecursiveRules(['string', 'max:255', 'regex:/^(https?:\/\/)?[a-z0-9]([a-z0-9.-]*[a-z0-9])?(:\d{1,5})?(\/\S*)?$/i'])
                    ->validationMessages(['*.regex' => 'Use a domain such as shop.example.com or a URL such as https://shop.example.com.'])
                    ->formatStateUsing(fn (?array $state): array => $state ?? [])
                    ->dehydrateStateUsing(fn (?array $state): ?array => static::normaliseDomains($state))
                    ->columnSpanFull(),
            ]);
    }
}
