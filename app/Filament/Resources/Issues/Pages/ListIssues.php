<?php

namespace App\Filament\Resources\Issues\Pages;

use App\Filament\Resources\Issues\IssueResource;
use App\Models\Project;
use Filament\Forms\Components\Select;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\Attributes\Computed;

class ListIssues extends ListRecords
{
    protected static string $resource = IssueResource::class;

    /**
     * Whether the bulk selection checkboxes are showing, see RecordSelectionToggle.
     */
    public bool $isSelectingRecords = false;

    /**
     * "Issues: <project>" while the list is filtered to a single project.
     */
    public function getTitle(): string|Htmlable
    {
        $title = parent::getTitle();

        return $this->filteredProjectName === null ? $title : "{$title}: {$this->filteredProjectName}";
    }

    /**
     * The project dropdown in the table toolbar. It reads and writes the
     * state of the table's Project filter, so the two always agree, and a
     * change runs Filament's own updatedTableFilters() like any filter.
     */
    public function projectSwitcher(Schema $schema): Schema
    {
        return $schema
            ->statePath('tableFilters.project_id')
            ->components([
                Select::make('value')
                    ->hiddenLabel()
                    ->placeholder('All projects')
                    ->options(fn (): array => Project::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->searchable()
                    ->live(),
            ]);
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
