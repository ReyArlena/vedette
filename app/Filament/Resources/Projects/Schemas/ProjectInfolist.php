<?php

namespace App\Filament\Resources\Projects\Schemas;

use App\Models\Project;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontFamily;

class ProjectInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Section::make('Connect your app')
                    ->description('Install the Sentry SDK in the app you want to monitor and point it at this DSN.')
                    ->columnSpan(2)
                    ->schema([
                        TextEntry::make('install')
                            ->label('Install')
                            ->state('composer require sentry/sentry-laravel')
                            ->fontFamily(FontFamily::Mono)
                            ->copyable(),
                        TextEntry::make('env')
                            ->label('.env')
                            ->state(fn (Project $record): string => "SENTRY_LARAVEL_DSN={$record->dsn()}")
                            ->fontFamily(FontFamily::Mono)
                            ->copyable()
                            ->helperText('Rotating the key from the header changes this DSN.'),
                    ]),
                Section::make('Overview')
                    ->columnSpan(1)
                    ->schema([
                        TextEntry::make('platform')
                            ->formatStateUsing(fn (string $state): string => ProjectForm::PLATFORMS[$state] ?? $state)
                            ->badge(),
                        TextEntry::make('repository')
                            ->label('Git repository')
                            ->fontFamily(FontFamily::Mono)
                            ->placeholder('-'),
                        TextEntry::make('allowed_origins')
                            ->label('Allowed origins (browser SDKs)')
                            ->state(fn (Project $record): array => $record->allowedOrigins())
                            ->formatStateUsing(fn (string $state): string => $state === '*' ? '* (any site)' : $state)
                            ->badge()
                            ->color('gray'),
                        TextEntry::make('domains')
                            ->state(fn (Project $record): array => $record->domains())
                            ->badge()
                            ->color('gray')
                            ->placeholder('-'),
                        TextEntry::make('unresolved_issues_count')
                            ->label('Unresolved issues')
                            ->numeric(),
                        TextEntry::make('issues_count')
                            ->label('All issues')
                            ->numeric(),
                        TextEntry::make('issues_max_last_seen')
                            ->label('Last event')
                            ->since()
                            ->placeholder('No events yet'),
                    ]),
            ]);
    }
}
