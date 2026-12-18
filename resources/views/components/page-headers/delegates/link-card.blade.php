@props([
    'title',
    'text',
    'url',
])

<a
    href="{{ $url }}"
    target="_blank"
    rel="noopener nofollow noreferrer"
    {{ $attributes->class('group relative flex flex-col flex-1 gap-2 overflow-hidden rounded md:rounded-xl px-4 py-3 md:px-6 md:py-4 font-semibold transition-default bg-theme-primary-100 ring-1 ring-inset ring-theme-primary-200 hover:ring-theme-primary-300 dim:bg-theme-dark-700 dark:bg-theme-dark-800 dark:ring-theme-dark-700 dark:hover:ring-theme-dark-600') }}
>
    @if (isset($background))
        <div {{ $background->attributes->class('absolute pointer-events-none') }} aria-hidden="true">
            {{ $background }}
        </div>
    @endif

    <span class="relative text-sm leading-4.25 text-theme-secondary-700 dark:text-theme-dark-200">
        {{ $title }}
    </span>

    <span class="flex relative items-center space-x-2 text-sm leading-5 md:text-base text-theme-primary-600 dark:text-theme-dark-blue-400 dark:group-hover:text-theme-dark-blue-500 group-hover:text-theme-primary-700">
        <span>{{ $text }}</span>

        <x-ark-icon
            name="arrows.arrow-external"
            size="xs"
            class="flex-shrink-0 text-theme-secondary-500 dark:text-theme-dark-500"
        />
    </span>
</a>
