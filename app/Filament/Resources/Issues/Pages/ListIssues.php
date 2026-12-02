<?php

namespace App\Filament\Resources\Issues\Pages;

use App\Enums\IssueStatus;
use App\Enums\Level;
use App\Filament\Resources\Issues\IssueResource;
use App\Models\Project;
use App\Models\ProjectFavicon;
use Filament\Forms\Components\Select;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Computed;

class ListIssues extends ListRecords
{
    protected static string $resource = IssueResource::class;

    /**
     * "Issues: <project>" while the list is filtered to a single project.
     */
    public function getTitle(): string|Htmlable
    {
        $title = parent::getTitle();

        return $this->filteredProjectName === null ? $title : "{$title}: {$this->filteredProjectName}";
    }

    /**
     * The filters come from the address alone; nothing is remembered between
     * visits, so the plain list address always shows every project. An old
     * link or bookmark can still name a project that has since been deleted,
     * which would filter the list down to nothing and show as a bare id in
     * the dropdown, so that filter is dropped.
     */
    public function bootedInteractsWithTable(): void
    {
        parent::bootedInteractsWithTable();

        $projectId = $this->tableFilters['project_id']['value'] ?? null;

        if (filled($projectId) && ! Project::query()->whereKey($projectId)->exists()) {
            $this->tableFilters['project_id']['value'] = null;
        }
    }

    /**
     * The project dropdown in the table toolbar. It reads and writes the
     * state of the table's Project filter, so the two always agree, and a
     * change runs Filament's own updatedTableFilters() like any filter.
     * The blank "All projects" option is the filter's empty state. Filament
     * shows only the first 50 options of a searchable dropdown unless told
     * otherwise; here every project is listed, so the limit is lifted.
     */
    public function projectSwitcher(Schema $schema): Schema
    {
        return $schema
            ->statePath('tableFilters.project_id')
            ->components([
                Select::make('value')
                    ->hiddenLabel()
                    ->placeholder('All projects')
                    ->options(fn (): array => ['' => 'All projects'] + $this->projectOptions())
                    ->allowHtml()
                    ->selectablePlaceholder(false)
                    ->searchable()
                    ->optionsLimit(0)
                    ->getSearchResultsUsing(fn (string $search): array => $this->projectOptions($search))
                    ->live(),
            ]);
    }

    /**
     * Projects for the dropdown, each with its favicon or, without one, a
     * small box holding its first letter. Labels are HTML.
     *
     * @return array<int, string>
     */
    public function projectOptions(?string $search = null): array
    {
        $favicons = ProjectFavicon::query()->get(['id', 'project_id', 'updated_at'])->keyBy('project_id');

        return Project::query()
            ->when(filled($search), fn (Builder $query) => $query->whereLike('name', '%'.addcslashes((string) $search, '%_\\').'%'))
            ->orderBy('name')
            ->get(['id', 'name'])
            ->mapWithKeys(fn (Project $project): array => [
                $project->id => view('filament.projects.option', [
                    'name' => $project->name,
                    'favicon' => $favicons->get($project->id)?->url(),
                ])->render(),
            ])
            ->all();
    }

    /**
     * The status dropdown beside it, tied to the Status filter the same way.
     */
    public function statusSwitcher(Schema $schema): Schema
    {
        return $schema
            ->statePath('tableFilters.status')
            ->components([
                Select::make('value')
                    ->hiddenLabel()
                    ->placeholder('Any status')
                    ->options(fn (): array => ['' => 'Any status'] + collect(IssueStatus::cases())
                        ->mapWithKeys(fn (IssueStatus $status): array => [$status->value => $status->getLabel()])
                        ->all())
                    ->selectablePlaceholder(false)
                    ->native(false)
                    ->live(),
            ]);
    }

    /**
     * The level dropdown, tied to the Level filter.
     */
    public function levelSwitcher(Schema $schema): Schema
    {
        return $schema
            ->statePath('tableFilters.level')
            ->components([
                Select::make('value')
                    ->hiddenLabel()
                    ->placeholder('Any level')
                    ->options(fn (): array => ['' => 'Any level'] + collect(Level::cases())
                        ->mapWithKeys(fn (Level $level): array => [$level->value => $level->getLabel()])
                        ->all())
                    ->selectablePlaceholder(false)
                    ->native(false)
                    ->live(),
            ]);
    }

    /**
     * The colour the level dropdown takes for the level it is filtering on,
     * the same one the level badges use; null while it shows any level.
     */
    public function levelSwitcherColor(): ?string
    {
        return Level::tryFrom((string) ($this->tableFilters['level']['value'] ?? ''))?->getColor();
    }

    /**
     * The Filament colour the status dropdown takes for the status it is
     * filtering on; null while it shows any status.
     */
    public function statusSwitcherColor(): ?string
    {
        return match (IssueStatus::tryFrom((string) ($this->tableFilters['status']['value'] ?? ''))) {
            IssueStatus::Unresolved => 'danger',
            IssueStatus::Resolved => 'success',
            IssueStatus::Ignored => 'info',
            null => null,
        };
    }

    #[Computed]
    public function filteredProjectName(): ?string
    {
        $projectId = $this->tableFilters['project_id']['value'] ?? null;

        if (blank($projectId)) {
            return null;
        }

        return Project::query()->whereKey($projectId)->value('name');
    }
}
