<?php

namespace App\Filament\Resources\Projects\Schemas;

use Filament\Forms\Components\Select;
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
            ]);
    }
}
