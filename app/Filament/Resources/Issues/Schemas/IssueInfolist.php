<?php

namespace App\Filament\Resources\Issues\Schemas;

use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontFamily;

class IssueInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make()
                    ->columns(['default' => 2, 'md' => 4, 'xl' => 6])
                    ->schema([
                        TextEntry::make('status')->badge(),
                        TextEntry::make('level')->badge(),
                        TextEntry::make('project.name')->label('Project'),
                        TextEntry::make('times_seen')->label('Events')->numeric(),
                        TextEntry::make('first_seen')->label('First seen')->since()->dateTimeTooltip(),
                        TextEntry::make('last_seen')->label('Last seen')->since()->dateTimeTooltip(),
                        TextEntry::make('last_release')
                            ->label('Last release')
                            ->fontFamily(FontFamily::Mono)
                            ->placeholder('-')
                            ->columnSpan(2),
                    ]),
                View::make('filament.issues.event-details'),
            ]);
    }
}
