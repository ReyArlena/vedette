{{-- Expects $values (array<string, string>) --}}
<dl class="divide-y divide-gray-100 text-sm dark:divide-white/5">
    @foreach ($values as $key => $value)
        <div class="grid grid-cols-1 gap-1 py-1.5 sm:grid-cols-3 sm:gap-4">
            <dt class="truncate font-medium text-gray-500 dark:text-gray-400" title="{{ $key }}">{{ $key }}</dt>
            <dd class="font-mono text-xs break-all text-gray-950 sm:col-span-2 dark:text-white">{{ $value }}</dd>
        </div>
    @endforeach
</dl>
