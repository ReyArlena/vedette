<?php

namespace App\Filament\Resources\Issues;

use App\Enums\IssueStatus;
use App\Filament\Resources\Issues\Pages\ListIssues;
use App\Filament\Resources\Issues\Pages\ViewIssue;
use App\Filament\Resources\Issues\Schemas\IssueInfolist;
use App\Filament\Resources\Issues\Tables\IssuesTable;
use App\Models\Issue;
use App\Models\Project;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Issues are created by ingestion only, so there are no create or edit pages.
 */
class IssueResource extends Resource
{
    protected static ?string $model = Issue::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBugAnt;

    protected static ?int $globalSearchSort = 2;

    protected static ?string $recordTitleAttribute = 'title';

    /**
     * The search box in the top bar finds projects only.
     */
    protected static bool $isGloballySearchable = false;

    protected static string|UnitEnum|null $navigationGroup = 'Monitoring';

    protected static ?int $navigationSort = 2;

    public static function canCreate(): bool
    {
        return false;
    }

    /**
     * @return Builder<Issue>
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('project:id,name');
    }

    /**
     * The issue list filtered to one project. Filters in the URL replace the
     * table's defaults, so the default "unresolved" status is included.
     */
    public static function urlForProject(Project|int $project): string
    {
        return static::getUrl('index', [
            'filters' => [
                'project_id' => ['value' => $project instanceof Project ? $project->id : $project],
                'status' => ['value' => IssueStatus::Unresolved->value],
            ],
        ], panel: 'admin');
    }

    public static function getNavigationBadge(): ?string
    {
        $count = Issue::query()->unresolved()->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function infolist(Schema $schema): Schema
    {
        return IssueInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return IssuesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListIssues::route('/'),
            'view' => ViewIssue::route('/{record}'),
        ];
    }
}
