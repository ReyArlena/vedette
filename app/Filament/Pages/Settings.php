<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\EventsChart;
use App\Jobs\PruneEvents;
use App\Jobs\TrimEventDetails;
use App\Support\Settings as AppSettings;
use App\Support\StorageStats;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Number;
use UnitEnum;

/**
 * @property-read Schema $form
 */
class Settings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static string|UnitEnum|null $navigationGroup = 'Platform';

    protected static ?int $navigationSort = 5;

    /**
     * Storage bar colour for whatever is left over: Catppuccin Mocha
     * surface 1, so it sits back against the dark panel.
     */
    protected const STORAGE_REMAINDER_COLOR = '#45475a';

    /**
     * A form reads better in a column than stretched across the window,
     * which the rest of the panel uses in full.
     */
    protected Width|string|null $maxContentWidth = Width::ThreeExtraLarge;

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    /**
     * Whether spike alerts are wanted once alert emails are on. While alert
     * emails are off the spike switch shows off, as nothing is sent, and
     * this keeps the choice so it comes back unchanged.
     */
    public bool $spikeAlertsWanted = true;

    public function mount(AppSettings $settings): void
    {
        $this->fillFromSettings($settings);
    }

    protected function fillFromSettings(AppSettings $settings): void
    {
        $state = $settings->formState();

        $this->spikeAlertsWanted = $state['spike_enabled'];
        $state['spike_enabled'] = $state['alerts_enabled'] && $state['spike_enabled'];

        $this->form->fill($state);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('Storage')
                    ->description('What the database is using now. Sizes are the database\'s own estimates and can lag behind. Reload the page to see the effect of a clean up.')
                    ->schema([
                        View::make('filament.settings.storage')
                            ->viewData(fn (): array => ['bars' => $this->storageBars()]),
                    ]),
                Section::make('Alert emails')
                    ->description('Users with email alerts switched on are emailed once when an issue is new, and every time a resolved issue comes back.')
                    ->afterHeader([
                        Toggle::make('alerts_enabled')
                            ->label('Send alert emails')
                            ->hiddenLabel()
                            ->live()
                            ->afterStateUpdated(function (bool $state, Get $get, Set $set): void {
                                if (! $state) {
                                    $this->spikeAlertsWanted = (bool) $get('spike_enabled');
                                }

                                $set('spike_enabled', $state && $this->spikeAlertsWanted);
                            }),
                    ])
                    ->schema([
                        TextInput::make('reminder_hours')
                            ->label('Remind about unresolved issues after')
                            ->helperText('If an unresolved issue is still happening this long after its last email, one "still occurring" email is sent the next time it happens. Ignored issues never remind. 0 switches reminders off.')
                            ->numeric()
                            ->integer()
                            ->minValue(0)
                            ->maxValue(8760)
                            ->suffix('hours')
                            ->required()
                            ->disabled(fn (Get $get): bool => ! $get('alerts_enabled'))
                            ->saved(),
                    ]),
                Section::make('Spike protection')
                    ->description(fn (Get $get): string => $get('alerts_enabled')
                        ? 'When one error in one project suddenly happens a lot, send a single "spiking" email and then pause that issue\'s spike emails. Other errors and other projects keep alerting as normal.'
                        : 'Alert emails are switched off, so no spike emails are sent either. Switch alert emails back on to use these settings.')
                    ->afterHeader([
                        Toggle::make('spike_enabled')
                            ->label('Send spike alerts')
                            ->hiddenLabel()
                            ->live()
                            ->disabled(fn (Get $get): bool => ! $get('alerts_enabled'))
                            ->saved(),
                    ])
                    ->schema([
                        Grid::make(1)->schema([
                            TextInput::make('spike_threshold')
                                ->label('Events')
                                ->helperText('This many events of the same issue...')
                                ->numeric()
                                ->integer()
                                ->minValue(2)
                                ->maxValue(100000)
                                ->required(),
                            TextInput::make('spike_window_minutes')
                                ->label('Within')
                                ->helperText('...within this time is a spike.')
                                ->numeric()
                                ->integer()
                                ->minValue(1)
                                ->maxValue(1440)
                                ->suffix('minutes')
                                ->required(),
                            TextInput::make('spike_mute_minutes')
                                ->label('Then pause for')
                                ->helperText('If it is still busy after the pause, one more spike email is sent.')
                                ->numeric()
                                ->integer()
                                ->minValue(1)
                                ->maxValue(10080)
                                ->suffix('minutes')
                                ->required(),
                        ])->disabled(fn (Get $get): bool => ! $get('alerts_enabled') || ! $get('spike_enabled'))->saved(),
                    ]),
                Section::make('Limits')
                    ->description('Caps on incoming traffic. 0 means no limit.')
                    ->schema([
                        TextInput::make('ingest_max_event_kb')
                            ->label('Maximum event size')
                            ->helperText('A single error event larger than this is dropped, and users with email alerts are told (at most once an hour per project). Sentry\'s own limit is 1,024 KB. 0 allows anything up to the 20 MB request limit.')
                            ->numeric()
                            ->integer()
                            ->minValue(0)
                            ->maxValue(20480)
                            ->suffix('KB')
                            ->required(),
                        TextInput::make('ingest_rate_limit_per_minute')
                            ->label('Error events per minute, per project')
                            ->helperText('0 means unlimited. Above the limit, apps are told to back off and their events are dropped.')
                            ->numeric()
                            ->integer()
                            ->minValue(0)
                            ->maxValue(10000000)
                            ->required(),
                        TextInput::make('api_rate_limit_per_minute')
                            ->label('API requests per minute, per user')
                            ->helperText('0 means unlimited. Applies to the /api/v1 endpoints used by agents and scripts.')
                            ->numeric()
                            ->integer()
                            ->minValue(0)
                            ->maxValue(100000)
                            ->required(),
                    ]),
                Section::make('Data retention')
                    ->description('How long events are stored, and how much of each is kept.')
                    ->schema([
                        TextInput::make('retention_days')
                            ->label('Keep events for')
                            ->helperText('Events older than this are deleted once a day, along with issues that have no events left. 0 keeps everything forever. Shortening this deletes the older ones in the background straight away, then rebuilds the events table to hand the disk space back (MariaDB and MySQL), which can take a while on a large database.')
                            ->numeric()
                            ->integer()
                            ->minValue(0)
                            ->maxValue(3650)
                            ->suffix('days')
                            ->required(),
                        TextInput::make('event_details_per_issue')
                            ->label('Retain stack traces for')
                            ->helperText('Older events of the issue lose their stack trace, request and breadcrumbs, which is nearly all of the space an event uses, but stay in every count and chart. 0 retains them for every event. Lowering this clears the older ones in the background straight away, then rebuilds the events table to hand the disk space back (MariaDB and MySQL), which can take a while on a large database.')
                            ->numeric()
                            ->integer()
                            ->minValue(0)
                            ->maxValue(1000000)
                            ->suffix('most recent events per issue')
                            ->required(),
                    ]),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                Form::make([EmbeddedSchema::make('form')])
                    ->id('form')
                    ->livewireSubmitHandler('save')
                    ->footer([
                        Actions::make([
                            Action::make('save')
                                ->label('Save settings')
                                ->submit('save')
                                ->keyBindings(['mod+s']),
                        ]),
                    ]),
            ]);
    }

    /**
     * The Storage section's bars: how the database divides between tables,
     * and how many events still have their stack trace.
     *
     * @return list<array{label: string, total: string|null, segments: list<array{label: string, value: string, amount: int, color: string}>}>
     */
    protected function storageBars(): array
    {
        $stats = app(StorageStats::class)->summary();
        $database = $stats['database_bytes'];
        $eventsTable = $stats['events_table_bytes'] ?? 0;
        $issuesTable = $stats['issues_table_bytes'] ?? 0;
        $cleared = $stats['events'] - $stats['events_with_details'];

        $size = fn (string $label, int $bytes, string $color): array => [
            'label' => $label, 'value' => Number::fileSize($bytes, precision: 1), 'amount' => $bytes, 'color' => $color,
        ];
        $count = fn (string $label, int $events, string $color): array => [
            'label' => $label, 'value' => number_format($events), 'amount' => $events, 'color' => $color,
        ];

        return [
            [
                'label' => 'Database',
                'total' => $database === null ? null : Number::fileSize($database, precision: 1),
                'segments' => $database === null ? [] : [
                    $size('Events', $eventsTable, EventsChart::PALETTE[0]),
                    $size('Issues', $issuesTable, EventsChart::PALETTE[1]),
                    $size('Everything else', max(0, $database - $eventsTable - $issuesTable), self::STORAGE_REMAINDER_COLOR),
                ],
            ],
            [
                'label' => 'Events',
                'total' => number_format($stats['events']).' stored',
                'segments' => [
                    $count('With stack trace', $stats['events_with_details'], EventsChart::PALETTE[2]),
                    $count('Stack trace cleared', $cleared, self::STORAGE_REMAINDER_COLOR),
                ],
            ],
        ];
    }

    public function save(AppSettings $settings): void
    {
        $state = $this->form->getState();
        $detailsKeptBefore = $settings->eventDetailsPerIssue();
        $retentionBefore = $settings->retentionDays();

        // Greyed out fields are saved like any other, so what the page shows
        // is what is stored. The merge only guards against a missing field.
        $state = [...$settings->formState(), ...$state];

        // The one exception: with alert emails off the spike switch only
        // shows off, and the choice it had is what is stored.
        if (! $state['alerts_enabled']) {
            $state['spike_enabled'] = $this->spikeAlertsWanted;
        }

        $settings->saveFormState($state);

        $this->fillFromSettings($settings);

        // A lower limit applies to the events already stored, not only to
        // new ones, so the space is freed in the background straight away.
        $detailsKept = $settings->eventDetailsPerIssue();
        $limitLowered = $detailsKept > 0 && ($detailsKeptBefore === 0 || $detailsKept < $detailsKeptBefore);

        if ($limitLowered) {
            TrimEventDetails::dispatch();
        }

        // The same goes for a shorter retention window.
        $retention = $settings->retentionDays();
        $retentionShortened = $retention > 0 && ($retentionBefore === 0 || $retention < $retentionBefore);

        if ($retentionShortened) {
            PruneEvents::dispatch();
        }

        $clearing = match (true) {
            $limitLowered && $retentionShortened => 'Older events are being deleted and older stack traces cleared',
            $retentionShortened => 'Older events are being deleted',
            $limitLowered => 'Older stack traces are being cleared',
            default => null,
        };

        Notification::make()
            ->title('Settings saved')
            ->body($clearing === null ? null : "{$clearing} in the background, then the disk space is handed back.")
            ->success()
            ->send();
    }
}
