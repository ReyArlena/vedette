<?php

namespace App\Filament\Resources\Issues\Schemas;

use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Grid;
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
                // One small box per fact: a single row on wide screens, two
                // rows when they no longer fit side by side.
                Grid::make(['default' => 2, 'md' => 4, 'xl' => 7])
                    ->schema([
                        static::box(TextEntry::make('status')->badge()),
                        static::box(TextEntry::make('level')->badge()),
                        static::box(TextEntry::make('project.name')->label('Project')),
                        static::box(TextEntry::make('times_seen')->label('Events')->numeric()),
                        static::box(TextEntry::make('first_seen')->label('First seen')->since()->dateTimeTooltip()),
                        static::box(TextEntry::make('last_seen')->label('Last seen')->since()->dateTimeTooltip()),
                        static::box(TextEntry::make('last_release')
                            ->label('Last release')
                            ->fontFamily(FontFamily::Mono)
                            ->placeholder('-')),
                    ]),
                View::make('filament.issues.event-details'),
            ]);
    }

    protected static function box(TextEntry $entry): Section
    {
        return Section::make()->compact()->schema([$entry]);
    }
}
