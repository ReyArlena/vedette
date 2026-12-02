@php
    $event = $this->currentEvent;
    $presenter = $this->presenter;
    $nav = $this->eventNavigation;
@endphp

<div class="flex flex-col gap-6">
    @if (! $event)
        <x-filament::section>
            <p class="text-sm text-gray-500 dark:text-gray-400">No events are stored for this issue.</p>
        </x-filament::section>
    @else
        {{-- Event bar: which event is shown and navigation between events --}}
        <x-filament::section compact>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex flex-wrap items-center gap-x-4 gap-y-2 text-sm">
                    <span class="font-semibold text-gray-950 dark:text-white">
                        Event {{ number_format($nav['position']) }} of {{ number_format($nav['total']) }}
                    </span>
                    @if ($nav['kept'] > 0 && $nav['total'] > $nav['kept'])
                        <span class="text-xs text-gray-500 dark:text-gray-400">stack traces retained for the {{ number_format($nav['kept']) }} most recent</span>
                    @endif
                    <span
                        class="cursor-pointer font-mono text-xs text-gray-500 hover:text-primary-600 dark:text-gray-400"
                        title="Copy event id"
                        x-data
                        x-on:click="navigator.clipboard.writeText(@js($event->event_id)); $tooltip('Copied', { timeout: 1500 })"
                    >{{ $event->event_id }}</span>
                    <span class="text-gray-500 dark:text-gray-400" title="{{ $event->received_at->toDayDateTimeString() }}">
                        {{ $event->received_at->diffForHumans() }}
                    </span>
                    @if ($event->environment)
                        <x-filament::badge color="gray">{{ $event->environment }}</x-filament::badge>
                    @endif
                    @if ($event->release)
                        <x-filament::badge color="info" class="font-mono">{{ $event->release }}</x-filament::badge>
                    @endif
                </div>

                <div class="flex items-center gap-1">
                    <x-filament::loading-indicator class="h-5 w-5 text-gray-400" wire:loading wire:target="showEvent" />
                    <x-filament::icon-button
                        icon="heroicon-o-chevron-double-left"
                        color="gray"
                        label="Oldest event"
                        tooltip="Oldest"
                        :disabled="$nav['older'] === null"
                        wire:click="showEvent({{ $nav['oldest'] ?? 'null' }})"
                        wire:loading.attr="disabled"
                    />
                    <x-filament::icon-button
                        icon="heroicon-o-chevron-left"
                        color="gray"
                        label="Older event"
                        tooltip="Older"
                        :disabled="$nav['older'] === null"
                        wire:click="showEvent({{ $nav['older'] ?? 'null' }})"
                        wire:loading.attr="disabled"
                    />
                    <x-filament::icon-button
                        icon="heroicon-o-chevron-right"
                        color="gray"
                        label="Newer event"
                        tooltip="Newer"
                        :disabled="$nav['newer'] === null"
                        wire:click="showEvent({{ $nav['newer'] ?? 'null' }})"
                        wire:loading.attr="disabled"
                    />
                    <x-filament::icon-button
                        icon="heroicon-o-chevron-double-right"
                        color="gray"
                        label="Latest event"
                        tooltip="Latest"
                        :disabled="$nav['newer'] === null"
                        wire:click="showEvent(null)"
                        wire:loading.attr="disabled"
                    />
                </div>
            </div>

            @php
                $eventRequest = $presenter->request();
                $eventLocation = $eventRequest === null ? $presenter->transaction() : null;
            @endphp

            @if ($eventRequest && $eventRequest['url'])
                <p class="mt-2 font-mono text-xs break-all text-gray-700 dark:text-gray-300">
                    @if ($eventRequest['method'])
                        <span class="font-semibold text-gray-950 dark:text-white">{{ $eventRequest['method'] }}</span>
                    @endif
                    @if ($linkUrl = $presenter->linkableRequestUrl())
                        <a href="{{ $linkUrl }}" target="_blank" rel="noopener noreferrer" class="hover:text-primary-600 hover:underline">{{ $linkUrl }}</a>
                    @else
                        <span>{{ $eventRequest['url'] }}</span>
                    @endif
                </p>
            @elseif ($eventLocation)
                <p class="mt-2 font-mono text-xs break-all text-gray-500 dark:text-gray-400">{{ $eventLocation }}</p>
            @endif
        </x-filament::section>

        {{-- Everything below belongs to one event; the key resets Alpine state when the event changes --}}
        <div
            wire:key="event-{{ $event->id }}"
            class="flex flex-col gap-6 transition-opacity"
            wire:loading.class="opacity-50"
            wire:target="showEvent"
        >
            @if (! $presenter->hasDetails())
                <x-filament::section>
                    <p class="text-sm text-gray-500 dark:text-gray-400">
                        The stack trace of this event is no longer stored. Stack traces, requests and breadcrumbs are retained for the {{ number_format($nav['kept']) }} most recent events of an issue; this one is still counted.
                    </p>
                </x-filament::section>
            @else
            @forelse ($presenter->exceptions() as $exceptionIndex => $exception)
                @php
                    // Open the crash site: the first app frame, or the top frame when none are app code.
                    $firstInAppIndex = collect($exception['frames'])->search(fn ($frame) => $frame['in_app']);
                    $openFrameIndex = $firstInAppIndex === false ? 0 : $firstInAppIndex;
                @endphp

                <div x-data="{ showAll: @js(! $exception['has_in_app']) }" wire:key="event-{{ $event->id }}-exception-{{ $exceptionIndex }}">
                    <x-filament::section :compact="$exceptionIndex > 0">
                        <x-slot name="heading">
                            <span class="font-mono">{{ $exception['type'] }}</span>
                            @if ($exceptionIndex > 0)
                                <span class="ms-2 text-xs font-normal text-gray-500">caused the exception above</span>
                            @endif
                        </x-slot>

                        @if ($exception['value'] !== '')
                            <x-slot name="description">
                                <span class="break-words whitespace-pre-wrap">{{ $exception['value'] }}</span>
                            </x-slot>
                        @endif

                        <x-slot name="afterHeader">
                            <div class="flex items-center gap-2">
                                @if ($exception['handled'] === false)
                                    <x-filament::badge color="danger">Unhandled</x-filament::badge>
                                @elseif ($exception['handled'] === true)
                                    <x-filament::badge color="gray">Handled</x-filament::badge>
                                @endif

                                @if ($exception['has_in_app'])
                                    <x-filament::button
                                        size="xs"
                                        color="gray"
                                        x-on:click="showAll = ! showAll"
                                    >
                                        <span x-text="showAll ? 'App frames only' : 'Show all frames'">Show all frames</span>
                                    </x-filament::button>
                                @endif
                            </div>
                        </x-slot>

                        @if ($exception['frames'] === [])
                            <p class="text-sm text-gray-500 dark:text-gray-400">No stack trace was sent with this exception.</p>
                        @else
                            <div class="-mx-2 divide-y divide-gray-100 overflow-hidden rounded-lg ring-1 ring-gray-950/5 dark:divide-white/5 dark:ring-white/10">
                                @foreach ($exception['frames'] as $frameIndex => $frame)
                                    <div
                                        x-data="{ open: @js($frameIndex === $openFrameIndex) }"
                                        x-show="showAll || @js($frame['in_app'])"
                                        @class([
                                            'bg-white dark:bg-gray-900' => $frame['in_app'],
                                            'bg-gray-50 dark:bg-white/5' => ! $frame['in_app'],
                                        ])
                                    >
                                        <button
                                            type="button"
                                            class="flex w-full items-start gap-2 px-3 py-2 text-left text-sm hover:bg-gray-50 dark:hover:bg-white/5"
                                            x-on:click="open = ! open"
                                            @disabled($frame['context'] === [] && $frame['vars'] === [])
                                        >
                                            <x-filament::icon
                                                icon="heroicon-m-chevron-right"
                                                class="mt-0.5 h-4 w-4 shrink-0 text-gray-400 transition-transform"
                                                x-bind:class="open && 'rotate-90'"
                                            />
                                            <span class="min-w-0 flex-1 font-mono text-xs leading-5">
                                                <span @class(['font-semibold text-gray-950 dark:text-white' => $frame['in_app'], 'text-gray-600 dark:text-gray-400' => ! $frame['in_app']])>{{ $frame['file'] ?? '<unknown file>' }}</span>
                                                @if ($frame['function'])
                                                    <span class="text-gray-400">in</span>
                                                    <span class="break-all text-gray-700 dark:text-gray-300">{{ $frame['function'] }}</span>
                                                @endif
                                                @if ($frame['line'])
                                                    <span class="text-gray-400">at line</span>
                                                    <span class="text-gray-700 dark:text-gray-300">{{ $frame['line'] }}</span>
                                                @endif
                                            </span>
                                            @if ($frame['in_app'])
                                                <x-filament::badge size="sm" color="primary">app</x-filament::badge>
                                            @endif
                                        </button>

                                        @if ($frame['context'] !== [] || $frame['vars'] !== [])
                                            <div x-show="open" x-cloak class="border-t border-gray-100 dark:border-white/5">
                                                @if ($frame['context'] !== [])
                                                    <div class="overflow-x-auto bg-gray-950 py-2 font-mono text-xs leading-5 text-gray-300">
                                                        @foreach ($frame['context'] as $line)
                                                            <div @class(['flex', 'bg-danger-500/20 text-white' => $line['current']])>
                                                                <span class="w-14 shrink-0 pe-3 text-right text-gray-500 select-none">{{ $line['line'] }}</span>
                                                                <pre class="pe-4 whitespace-pre">{{ $line['code'] }}</pre>
                                                            </div>
                                                        @endforeach
                                                    </div>
                                                @endif

                                                @if ($frame['vars'] !== [])
                                                    <div class="px-4 py-2">
                                                        @include('filament.issues.partials.key-value', ['values' => $frame['vars']])
                                                    </div>
                                                @endif
                                            </div>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </x-filament::section>
                </div>
            @empty
                <x-filament::section heading="Message">
                    <p class="font-mono text-sm break-words whitespace-pre-wrap text-gray-950 dark:text-white">{{ $presenter->message() ?? '(empty message)' }}</p>
                </x-filament::section>
            @endforelse

            @php($breadcrumbs = $presenter->breadcrumbs())
            @if ($breadcrumbs !== [])
                <x-filament::section heading="Breadcrumbs" :description="count($breadcrumbs) . ' recorded before the error'" collapsible>
                    <div class="-mx-2 overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                                @foreach (array_reverse($breadcrumbs) as $crumb)
                                    <tr class="align-top">
                                        <td class="py-1.5 ps-2 pe-3 font-mono text-xs whitespace-nowrap text-gray-500">{{ $crumb['time'] }}</td>
                                        <td class="py-1.5 pe-3 whitespace-nowrap">
                                            <x-filament::badge size="sm" :color="match ($crumb['level']) { 'error', 'fatal' => 'danger', 'warning' => 'warning', default => 'gray' }">
                                                {{ $crumb['category'] ?? 'default' }}
                                            </x-filament::badge>
                                        </td>
                                        <td class="w-full py-1.5 pe-2">
                                            @if ($crumb['message'])
                                                <div class="font-mono text-xs break-all text-gray-950 dark:text-white">{{ $crumb['message'] }}</div>
                                            @endif
                                            @if ($crumb['data'] !== [])
                                                <div class="mt-0.5 font-mono text-xs break-all text-gray-500">
                                                    @foreach ($crumb['data'] as $key => $value)
                                                        <span class="me-3">{{ $key }}=<span class="text-gray-700 dark:text-gray-300">{{ $value }}</span></span>
                                                    @endforeach
                                                </div>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </x-filament::section>
            @endif

            <div class="grid grid-cols-1 gap-6 xl:grid-cols-2">
                @if ($request = $presenter->request())
                    <x-filament::section heading="Request" collapsible>
                        <p class="mb-3 font-mono text-sm break-all text-gray-950 dark:text-white">
                            <span class="font-semibold">{{ $request['method'] }}</span> {{ $request['url'] }}
                        </p>
                        @foreach (['query' => 'Query', 'data' => 'Body', 'headers' => 'Headers'] as $part => $label)
                            @if ($request[$part] !== [])
                                <h4 class="mt-3 mb-1 text-xs font-semibold tracking-wide text-gray-500 uppercase">{{ $label }}</h4>
                                @include('filament.issues.partials.key-value', ['values' => $request[$part]])
                            @endif
                        @endforeach
                    </x-filament::section>
                @endif

                @if (($tags = $presenter->tags()) !== [])
                    <x-filament::section heading="Tags" collapsible>
                        @include('filament.issues.partials.key-value', ['values' => $tags])
                    </x-filament::section>
                @endif

                @foreach ($presenter->contexts() as $name => $values)
                    <x-filament::section :heading="match ($name) { 'os' => 'OS', default => str($name)->headline() }" collapsible>
                        @include('filament.issues.partials.key-value', ['values' => $values])
                    </x-filament::section>
                @endforeach
            </div>

            <div x-data="{ open: false }">
                <x-filament::section heading="Raw event" description="The payload exactly as the SDK sent it.">
                    <x-slot name="afterHeader">
                        <x-filament::button size="xs" color="gray" x-on:click="open = ! open">
                            <span x-text="open ? 'Hide' : 'Show'">Show</span>
                        </x-filament::button>
                    </x-slot>

                    <template x-if="open">
                        <pre class="max-h-[32rem] overflow-auto rounded-lg bg-gray-950 p-4 font-mono text-xs leading-5 text-gray-300">{{ $presenter->rawJson() }}</pre>
                    </template>
                </x-filament::section>
            </div>
            @endif
        </div>
    @endif
</div>
