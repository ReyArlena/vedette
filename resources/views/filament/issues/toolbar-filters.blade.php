{{-- Rendered in the issues table toolbar; $this is the ListIssues page. --}}
<div class="fi-ta-toolbar-filters">
    <div @class(['w-56 *:w-full', 'fi-ta-toolbar-filter-active' => filled($this->tableFilters['project_id']['value'] ?? null)])>
        {{ $this->projectSwitcher }}
    </div>

    <div @class(['w-40 *:w-full', 'fi-ta-toolbar-filter-active' => filled($this->tableFilters['status']['value'] ?? null)])>
        {{ $this->statusSwitcher }}
    </div>
</div>
