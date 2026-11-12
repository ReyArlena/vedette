<?php

namespace App\Filament\Pages;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

/**
 * The Horizon queue dashboard, embedded in the panel. Horizon is served
 * from the same site, so it runs in an iframe with the same session.
 */
class Horizon extends Page
{
    protected string $view = 'filament.pages.horizon';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQueueList;

    protected static ?string $navigationLabel = 'Horizon';

    protected static ?string $title = 'Horizon';

    /**
     * Not "horizon": that URL belongs to Horizon's own dashboard, which the
     * iframe loads.
     */
    protected static ?string $slug = 'queues';

    protected static ?int $navigationSort = 9;

    public function horizonUrl(): string
    {
        return url(config('horizon.path', 'horizon'));
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('openInNewTab')
                ->label('Open in new tab')
                ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                ->color('gray')
                ->url($this->horizonUrl(), shouldOpenInNewTab: true),
        ];
    }
}
