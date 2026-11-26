{{-- Expects $level (App\Enums\Level) and $status (App\Enums\IssueStatus) --}}
<span class="flex flex-wrap gap-1.5">
    <x-filament::badge :color="$level->getColor()">{{ $level->getLabel() }}</x-filament::badge>
    <x-filament::badge :color="$status->getColor()">{{ $status->getLabel() }}</x-filament::badge>
</span>
