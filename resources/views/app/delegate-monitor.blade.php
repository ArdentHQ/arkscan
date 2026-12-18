@component('layouts.app')
    <x-metadata page="delegate-monitor" />

    @section('content')
        <x-page-headers.generic
            :title="trans('pages.delegate-monitor.title')"
            :subtitle="trans('pages.delegate-monitor.subtitle')"
        />

        <livewire:delegates.monitor />

        <div class="md:px-10 md:pb-8 md:mx-auto md:-mt-2 md:max-w-7xl">
            <x-lighthouse-banner />
        </div>
    @endsection
@endcomponent
