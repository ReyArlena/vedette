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
                    ->autofocus(),
                Select::make('platform')
                    ->options(self::PLATFORMS)
                    ->default('php')
                    ->required()
                    ->native(false),
            ]);
    }
}
