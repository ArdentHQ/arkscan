@props([
    'voterCount',
    'totalVoted',
    'missedBlocks',
    'delegatesMissed',
    'votesPercentage',
])

<x-page-headers.generic
    :title="trans('pages.delegates.title')"
    :subtitle="trans('pages.delegates.subtitle')"
>
    <div class="grid flex-1 grid-cols-1 gap-2 sm:grid-cols-2 md:gap-3 xl:grid-cols-4">
        <x-page-headers.delegates.missed-blocks
            :missed-blocks="$missedBlocks"
            :delegates-missed="$delegatesMissed"
        />

        <x-page-headers.delegates.voting
            :voter-count="$voterCount"
            :total-voted="$totalVoted"
            :votes-percentage="$votesPercentage"
        />

        <x-page-headers.delegates.link-card
            :title="trans('pages.delegates.get_started.title')"
            :text="trans('pages.delegates.get_started.action')"
            :url="trans('urls.docs.validator')"
        />

        <x-page-headers.delegates.link-card
            :title="trans('pages.delegates.lighthouse.title')"
            :text="trans('pages.delegates.lighthouse.action')"
            :url="trans('urls.lighthouse')"
        >
            <x-slot name="background" class="hidden top-4 sm:block -right-[5px] w-[76px] h-[76px] text-theme-primary-200 dim:text-theme-dark-600 dark:text-theme-dark-700">
                <x-ark-icon name="app-lighthouse.logo" size="full" />
            </x-slot>
        </x-page-headers.delegates.link-card>
    </div>
</x-page-headers.generic>
