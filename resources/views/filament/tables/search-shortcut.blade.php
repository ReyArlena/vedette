{{--
    Rendered after every table's search box. Ctrl Shift K (Cmd Shift K on a
    Mac) focuses that box, and the key cap sits at its end. The theme only
    shows it when a search box is actually there.
--}}
@php
    $isMac = \Filament\Support\Enums\Platform::detect() === \Filament\Support\Enums\Platform::Mac;
@endphp

<span
    x-data
    x-mousetrap.global.mod-shift-k="$el.closest('.fi-ta-header-toolbar')?.querySelector('.fi-ta-search-field input')?.focus()"
    class="fi-ta-search-shortcut"
    aria-hidden="true"
>
    <kbd class="fi-key-cap">{{ $isMac ? '⌘⇧K' : 'CTRL+SHIFT+K' }}</kbd>
</span>
