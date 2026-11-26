<?php

namespace App\Filament\Pages;

use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontFamily;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Laravel\Sanctum\PersonalAccessToken;
use UnitEnum;

/**
 * Personal access tokens for the /api/v1 API, for agents and scripts.
 *
 * Tokens belong to the signed-in user and act as them. Only a hash is
 * stored, so the token is shown once, straight after it is created.
 */
class ApiTokens extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedKey;

    protected static string|UnitEnum|null $navigationGroup = 'Platform';

    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'API tokens';

    protected static ?string $title = 'API tokens';

    protected static ?string $slug = 'api-tokens';

    /**
     * @var array<string, string>
     */
    public const ACCESS = [
        'read' => 'Read only',
        'write' => 'Read and write',
    ];

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => $this->user()->tokens()->getQuery())
            ->heading('Your tokens')
            ->description('Send a token as "Authorization: Bearer <token>" to the /api/v1 endpoints. Tokens act as you.')
            ->defaultSort('created_at', 'desc')
            ->paginated(false)
            ->emptyStateHeading('No API tokens yet')
            ->emptyStateDescription('Create a token to let an agent or script read issues, or resolve them with a read and write token.')
            ->columns([
                TextColumn::make('name')->weight('medium'),
                TextColumn::make('abilities')
                    ->label('Access')
                    ->badge()
                    ->state(fn (PersonalAccessToken $record): string => in_array('write', $record->abilities, true) ? self::ACCESS['write'] : self::ACCESS['read'])
                    ->color(fn (string $state): string => $state === self::ACCESS['write'] ? 'warning' : 'gray'),
                TextColumn::make('last_used_at')->label('Last used')->since()->dateTimeTooltip()->placeholder('Never'),
                TextColumn::make('expires_at')->label('Expires')->since()->dateTimeTooltip()->placeholder('Never'),
                TextColumn::make('created_at')->label('Created')->since()->dateTimeTooltip(),
            ])
            ->headerActions([$this->createTokenAction()])
            ->recordUrl(null)
            ->recordAction(null)
            ->actionsColumnLabel('Actions')
            ->recordActions([
                ActionGroup::make([
                    Action::make('revoke')
                        ->label('Revoke token')
                        ->icon(Heroicon::OutlinedTrash)
                        ->color('danger')
                        ->requiresConfirmation()
                        ->modalDescription('Anything using this token will stop working immediately.')
                        ->action(fn (PersonalAccessToken $record) => $record->delete()),
                ])
                    ->label('Actions')
                    ->hiddenLabel()
                    ->button()
                    ->color('gray'),
            ]);
    }

    protected function createTokenAction(): Action
    {
        return Action::make('createToken')
            ->label('Create token')
            ->icon(Heroicon::OutlinedPlus)
            ->modalWidth('md')
            ->schema([
                TextInput::make('name')
                    ->label('Token name')
                    ->placeholder('Claude on my laptop')
                    ->required()
                    ->maxLength(255),
                Select::make('access')
                    ->options(self::ACCESS)
                    ->default('read')
                    ->required()
                    ->native(false)
                    ->helperText('Read and write also allows resolving, ignoring and reopening issues.'),
                Select::make('expires_in_days')
                    ->label('Expires')
                    ->options(['30' => 'In 30 days', '90' => 'In 90 days', '365' => 'In a year', 'never' => 'Never'])
                    ->default('90')
                    ->required()
                    ->native(false),
            ])
            ->action(function (array $data): void {
                $abilities = $data['access'] === 'write' ? ['read', 'write'] : ['read'];
                $expiresAt = $data['expires_in_days'] === 'never' ? null : now()->addDays((int) $data['expires_in_days']);

                $token = $this->user()->createToken($data['name'], $abilities, $expiresAt);

                $this->replaceMountedAction('showToken', ['token' => $token->plainTextToken]);
            });
    }

    /**
     * Shows a new token once; it cannot be retrieved again.
     */
    public function showTokenAction(): Action
    {
        return Action::make('showToken')
            ->modalHeading('Copy your new token')
            ->modalDescription('This is the only time it is shown. Store it somewhere safe, such as your password manager.')
            ->modalWidth('lg')
            ->schema(fn (array $arguments): array => [
                TextEntry::make('token')
                    ->hiddenLabel()
                    ->state($arguments['token'] ?? '')
                    ->fontFamily(FontFamily::Mono)
                    ->copyable()
                    ->copyMessage('Token copied'),
            ])
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Done');
    }

    protected function user(): User
    {
        /** @var User */
        return auth()->user();
    }
}
