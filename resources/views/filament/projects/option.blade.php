{{-- A project in a dropdown. Expects $name (string) and $favicon (image URL or null). --}}
<span class="flex items-center gap-2">
    @if ($favicon)
        <img src="{{ $favicon }}" alt="" class="size-4 shrink-0 rounded-sm">
    @else
        <span class="flex size-4 shrink-0 items-center justify-center rounded-sm bg-gray-950/5 text-[0.625rem] leading-none font-semibold text-gray-500 uppercase dark:bg-white/10 dark:text-gray-400">{{ mb_substr($name, 0, 1) }}</span>
    @endif

    <span class="truncate">{{ $name }}</span>
</span>
