{{--
    Esc clears the search box it is pressed in: the one in the top bar and
    the one above any table. The input event lets Livewire see the change.
--}}
<span
    x-data
    x-on:keydown.escape.window.capture="
        const input = $event.target.closest?.('.fi-global-search-field input, .fi-ta-search-field input')

        if (input && input.value !== '') {
            input.value = ''
            input.dispatchEvent(new Event('input', { bubbles: true }))
        }
    "
    hidden
></span>
