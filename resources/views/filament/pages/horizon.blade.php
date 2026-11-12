<x-filament-panels::page>
    {{-- wire:ignore keeps Livewire from re-rendering (and reloading) the iframe --}}
    <div wire:ignore class="overflow-hidden rounded-xl ring-1 ring-white/10">
        <iframe
            src="{{ $this->horizonUrl() }}"
            title="Horizon"
            class="block w-full border-0 bg-gray-950"
            style="height: calc(100dvh - 12rem); min-height: 32rem;"
        ></iframe>
    </div>
</x-filament-panels::page>
