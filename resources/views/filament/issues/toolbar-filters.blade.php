{{-- Rendered in the issues table toolbar; $this is the ListIssues page. --}}
@php
    $statusColor = $this->statusSwitcherColor();
    $levelColor = $this->levelSwitcherColor();
@endphp

<div class="fi-ta-toolbar-filters">
    <div @class(['w-56 *:w-full', 'fi-ta-toolbar-filter-active fi-color-primary' => filled($this->tableFilters['project_id']['value'] ?? null)])>
        {{ $this->projectSwitcher }}
    </div>

    <div @class(['w-40 *:w-full', "fi-ta-toolbar-filter-active fi-color-{$statusColor}" => $statusColor !== null])>
        {{ $this->statusSwitcher }}
    </div>

    <div @class(['w-36 *:w-full', "fi-ta-toolbar-filter-active fi-color-{$levelColor}" => $levelColor !== null])>
        {{ $this->levelSwitcher }}
    </div>
</div>
