<?php

namespace App\Filament\Resources\Issues\Pages;

use App\Filament\Resources\Issues\IssueResource;
use App\Models\Project;
use Filament\Resources\Pages\ListRecords;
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
