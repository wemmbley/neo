@extends('admin::Layout')

@section('content')
    <div class="mb-6">
        <h1 class="text-2xl font-semibold">{{ $title }}</h1>
        <p class="mt-1 max-w-2xl text-sm text-[#52606d]">{{ __('admin::ui.updates.lead') }}</p>
    </div>

    <div class="grid max-w-5xl gap-5 lg:grid-cols-2">
        <section class="admin-card p-5">
            <h2 class="mb-3 text-sm font-semibold text-[#1d2733]">{{ __('admin::ui.updates.runtime') }}</h2>
            <dl class="grid grid-cols-[9rem_minmax(0,1fr)] gap-x-4 gap-y-2 text-sm">
                <dt class="text-[#52606d]">PHP</dt><dd class="font-mono">{{ $php }}</dd>
                <dt class="text-[#52606d]">SAPI</dt><dd class="font-mono">{{ $sapi }}</dd>
                <dt class="text-[#52606d]">{{ __('admin::ui.updates.os') }}</dt><dd class="font-mono">{{ $os }}</dd>
                @if($env !== '')
                    <dt class="text-[#52606d]">APP_ENV</dt><dd class="font-mono">{{ $env }}</dd>
                @endif
            </dl>
        </section>

        <section class="admin-card p-5">
            <h2 class="mb-3 text-sm font-semibold text-[#1d2733]">{{ __('admin::ui.updates.extensions') }}</h2>
            @if($extensions === [])
                <p class="text-sm text-[#52606d]">{{ __('admin::ui.updates.none') }}</p>
            @else
                <dl class="grid grid-cols-[9rem_minmax(0,1fr)] gap-x-4 gap-y-2 text-sm">
                    @foreach($extensions as $name => $version)
                        <dt class="text-[#52606d]">{{ $name }}</dt><dd class="font-mono">{{ $version !== '' ? $version : '—' }}</dd>
                    @endforeach
                </dl>
            @endif
        </section>

        <section class="admin-card p-5 lg:col-span-2">
            <h2 class="mb-3 text-sm font-semibold text-[#1d2733]">{{ __('admin::ui.updates.modules') }}</h2>
            <dl class="grid grid-cols-[9rem_minmax(0,1fr)] gap-x-4 gap-y-2 text-sm">
                @foreach($modules as $name => $date)
                    <dt class="font-medium">{{ $name }}</dt><dd class="text-[#52606d]">{{ $date !== '' ? __('admin::ui.updates.changed', ['date' => $date]) : '—' }}</dd>
                @endforeach
            </dl>
        </section>
    </div>
@endsection
