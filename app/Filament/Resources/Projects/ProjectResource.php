<?php

namespace App\Filament\Resources\Projects;

use App\Filament\Resources\Issues\IssueResource;
use App\Filament\Resources\Projects\Pages\CreateProject;
use App\Filament\Resources\Projects\Pages\EditProject;
use App\Filament\Resources\Projects\Pages\ListProjects;
use App\Filament\Resources\Projects\Pages\ViewProject;
use App\Filament\Resources\Projects\Schemas\ProjectForm;
use App\Filament\Resources\Projects\Schemas\ProjectInfolist;
use App\Filament\Resources\Projects\Tables\ProjectsTable;
use App\Models\Project;
use App\Support\ProjectLookup;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;
use UnitEnum;

class ProjectResource extends Resource
{
    protected static ?string $model = Project::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?int $globalSearchSort = 1;

    protected static ?string $recordTitleAttribute = 'name';

    protected static string|UnitEnum|null $navigationGroup = 'Monitoring';

    protected static ?int $navigationSort = 1;

    /**
     * Counts and last event time come from aggregate subqueries, so neither
     * the list nor the view page loads issues.
     *
     * @return Builder<Project>
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->withCount([
                'issues',
                'issues as unresolved_issues_count' => fn (Builder $query) => $query->unresolved(),
            ])
            ->withMax('issues', 'last_seen');
    }

    /**
     * Global search matches name, slug, repository, or a pasted DSN or key.
     */
    protected static function applyGlobalSearchAttributeConstraints(Builder $query, string $search): void
    {
        app(ProjectLookup::class)->filter($query, $search);
    }

    /**
     * Search results need each project's favicon, but not the image itself.
     *
     * @return Builder<Project>
     */
    public static function getGlobalSearchEloquentQuery(): Builder
    {
        return parent::getGlobalSearchEloquentQuery()
            ->with(['favicon' => fn (HasOne $query) => $query->select(['id', 'project_id', 'updated_at'])]);
    }

    /**
     * The project's name with its favicon, or its first letter in a box.
     */
    public static function getGlobalSearchResultTitle(Model $record): string|Htmlable
    {
        return view('filament.projects.option', [
            'name' => $record->name,
            'favicon' => $record->favicon?->url(),
        ]);
    }

    /**
     * A search result opens the project's issues, not the project page.
     */
    public static function getGlobalSearchResultUrl(Model $record): string
    {
        return IssueResource::urlForProject($record);
    }

    /**
     * @return array<string, string>
     */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return array_filter(['Repository' => $record->repository]);
    }

    public static function form(Schema $schema): Schema
    {
        return ProjectForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return ProjectInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ProjectsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProjects::route('/'),
            'create' => CreateProject::route('/create'),
            'view' => ViewProject::route('/{record}'),
            'edit' => EditProject::route('/{record}/edit'),
        ];
    }
}
