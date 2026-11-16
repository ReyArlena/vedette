<?php

namespace App\Filament\Pages;

use App\Support\Settings as AppSettings;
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
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * @property-read Schema $form
 */
class Settings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static string|UnitEnum|null $navigationGroup = 'Platform';

    protected static ?int $navigationSort = 2;

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    public function mount(AppSettings $settings): void
    {
        $this->form->fill($settings->formState());
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('Alert emails')
                    ->description('Users with email alerts switched on are emailed when an issue is new or comes back after being resolved.')
                    ->schema([
                        Toggle::make('alerts_enabled')
                            ->label('Send alert emails')
                            ->live(),
                        TextInput::make('cooldown_minutes')
                            ->label('Cooldown per issue')
                            ->helperText('After a new issue or regression email, the same issue will not send another one for this long.')
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->maxValue(10080)
                            ->suffix('minutes')
                            ->required()
                            ->disabled(fn (Get $get): bool => ! $get('alerts_enabled')),
                    ]),
                Section::make('Spike protection')
                    ->description('When one error in one project suddenly happens a lot, send a single "spiking" email and then pause that issue\'s spike emails. Other errors and other projects keep alerting as normal.')
                    ->schema([
                        Toggle::make('spike_enabled')
                            ->label('Send spike alerts')
                            ->live()
                            ->disabled(fn (Get $get): bool => ! $get('alerts_enabled')),
                        Grid::make(3)->schema([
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
                        ])->disabled(fn (Get $get): bool => ! $get('alerts_enabled') || ! $get('spike_enabled')),
                    ]),
                Section::make('API')
                    ->description('Limits for the /api/v1 endpoints used by agents and scripts.')
                    ->schema([
                        TextInput::make('api_rate_limit_per_minute')
                            ->label('Requests per minute, per user')
                            ->helperText('0 means unlimited.')
                            ->numeric()
                            ->integer()
                            ->minValue(0)
                            ->maxValue(100000)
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

    public function save(AppSettings $settings): void
    {
        $state = $this->form->getState();

        // Disabled fields are left out of the state; keep their saved values.
        $settings->saveFormState([...$settings->formState(), ...$state]);

        $this->form->fill($settings->formState());

        Notification::make()->title('Settings saved')->success()->send();
    }
}
