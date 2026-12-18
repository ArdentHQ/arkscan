<div {{ $attributes->class('flex overflow-hidden relative flex-col gap-3 py-3 px-6 sm:min-h-[76px] font-semibold bg-white rounded-xl border sm:flex-row sm:justify-between sm:items-center border-theme-danger-100 dark:bg-theme-dark-900 dark:border-theme-dark-700') }}>
    <div class="absolute top-0 left-0 w-40 pointer-events-none h-[76px] text-theme-danger-100 dark:text-theme-dark-800" aria-hidden="true">
        <x-ark-icon name="app-lighthouse.rays" size="full" />
    </div>

    <div class="flex relative items-center space-x-3">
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
