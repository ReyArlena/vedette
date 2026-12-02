{{--
    Expects $bars: list of [label, total, segments], each segment
    [label, value, amount, color]. A bar with total null has no figures.
--}}
<div class="flex flex-col gap-6">
    @foreach ($bars as $bar)
        @php($sum = array_sum(array_column($bar['segments'], 'amount')))

        <div>
            <div class="flex items-baseline justify-between gap-3">
                <span class="text-sm font-medium text-gray-950 dark:text-white">{{ $bar['label'] }}</span>
                <span class="text-sm text-gray-500 dark:text-gray-400">{{ $bar['total'] ?? 'Not available' }}</span>
            </div>

            <div
                class="mt-2 flex h-4 overflow-hidden rounded-md bg-gray-100 dark:bg-white/5"
                role="img"
                aria-label="{{ $bar['label'] }}: {{ collect($bar['segments'])->map(fn ($segment) => $segment['label'].' '.$segment['value'])->join(', ') }}"
            >
                @foreach ($bar['segments'] as $segment)
                    @if ($segment['amount'] > 0)
                        <div
                            title="{{ $segment['label'] }}: {{ $segment['value'] }}"
                            style="flex: {{ $segment['amount'] }} 1 0%; min-width: 3px; background-color: {{ $segment['color'] }}"
                        ></div>
                    @endif
                @endforeach
            </div>

            @if ($bar['total'] !== null)
                <dl class="mt-2.5 flex flex-wrap gap-x-5 gap-y-1.5 text-xs">
                    @foreach ($bar['segments'] as $segment)
                        <div class="flex items-center gap-1.5">
                            <span class="h-2 w-2 shrink-0 rounded-full" style="background-color: {{ $segment['color'] }}"></span>
                            <dt class="text-gray-500 dark:text-gray-400">{{ $segment['label'] }}</dt>
                            <dd class="font-medium text-gray-950 dark:text-white">
                                {{ $segment['value'] }}
                                <span class="font-normal text-gray-500 dark:text-gray-400">({{ $sum > 0 ? round($segment['amount'] / $sum * 100) : 0 }}%)</span>
                            </dd>
                        </div>
                    @endforeach
                </dl>
            @endif
        </div>
    @endforeach
</div>
