{{-- Above the heading on an issue's page; $this is the ViewIssue page. Links to the project's issues. --}}
@php
    $project = $this->record->project;
@endphp

<a
    href="{{ \App\Filament\Resources\Issues\IssueResource::urlForProject($project) }}"
    wire:navigate
    class="fi-issue-project-line"
>
    @include('filament.projects.option', ['name' => $project->name, 'favicon' => $project->faviconUrl()])
</a>
