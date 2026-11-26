{{-- Rendered in the issues table toolbar; $this is the ListIssues page. --}}
<div class="fi-ta-toolbar-filters">
    <div class="w-56 *:w-full">{{ $this->projectSwitcher }}</div>
    <div class="w-40 *:w-full">{{ $this->statusSwitcher }}</div>
</div>
