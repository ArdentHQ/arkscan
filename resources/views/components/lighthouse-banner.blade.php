<div {{ $attributes->class('flex overflow-hidden relative flex-col gap-4 py-4 px-6 font-semibold bg-white border-t md:flex-row md:gap-3 md:justify-between md:items-center md:py-3 md:rounded-xl md:border border-theme-danger-100 dark:bg-theme-dark-900 dark:border-theme-dark-700') }}>
    <div class="absolute left-0 top-1 w-40 pointer-events-none md:top-0 h-[76px] text-theme-danger-100 dark:text-theme-dark-800" aria-hidden="true">
        <x-ark-icon name="app-lighthouse.rays" size="full" />
    </div>

    <div class="flex relative items-center space-x-3 min-h-[50px]">
        <div class="flex flex-shrink-0 justify-center items-center w-12 h-12 rounded-full bg-theme-danger-100 text-theme-danger-400 dark:bg-theme-dark-800" aria-hidden="true">
            <x-ark-icon name="app-lighthouse.logo" size="w-[42px] h-[42px]" />
        </div>

        <div class="flex flex-col space-y-1">
            <span class="text-lg font-bold leading-5.25 text-theme-secondary-900 dark:text-theme-dark-50">
                @lang('general.lighthouse.title')
            </span>

            <span class="text-sm leading-4.25 text-theme-secondary-700 dark:text-theme-dark-200">
                @lang('general.lighthouse.subtitle')
            </span>
        </div>
    </div>

    <x-ark-external-link
        class="!flex relative items-center justify-center space-x-2 button-primary py-1.5 px-4"
        :url="trans('urls.lighthouse')"
        inner-class="leading-5"
        icon-class="inline relative flex-shrink-0 text-theme-primary-300"
        icon-size="sm"
    >
        <span>@lang('general.lighthouse.action')</span>
    </x-ark-external-link>
</div>
