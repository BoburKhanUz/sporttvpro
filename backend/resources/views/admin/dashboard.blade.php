@extends('layouts.admin')
@section('title', __('Dashboard'))

@section('content')

{{-- Stats Cards --}}
<div class="grid sm:grid-cols-2 lg:grid-cols-5 gap-4 mb-8">
    <div class="bg-slate-900 border border-slate-800 rounded-2xl p-6 hover:border-slate-700 transition-colors">
        <div class="flex items-center justify-between mb-3">
            <p class="text-sm text-slate-500">{{ __('Channels') }}</p>
            <div class="w-10 h-10 rounded-xl bg-blue-500/10 flex items-center justify-center"><i class="fa-solid fa-tv text-blue-400"></i></div>
        </div>
        <p class="text-3xl font-bold">{{ $stats['channels'] }}</p>
        <p class="text-xs text-emerald-400 mt-2"><i class="fa-solid fa-circle-check mr-1"></i>{{ $stats['active_channels'] }} {{ __('active') }}</p>
    </div>
    <div class="bg-slate-900 border border-slate-800 rounded-2xl p-6 hover:border-slate-700 transition-colors">
        <div class="flex items-center justify-between mb-3">
            <p class="text-sm text-slate-500">{{ __('Streams') }}</p>
            <div class="w-10 h-10 rounded-xl bg-red-500/10 flex items-center justify-center"><i class="fa-solid fa-tower-broadcast text-red-400"></i></div>
        </div>
        <p class="text-3xl font-bold">{{ $stats['streams'] }}</p>
        <p class="text-xs mt-2 {{ $streamHealth['online'] > 0 ? 'text-emerald-400' : 'text-slate-500' }}">
            <i class="fa-solid fa-signal mr-1"></i>{{ $streamHealth['online'] }} {{ __('healthy') }}
        </p>
    </div>
    <div class="bg-slate-900 border border-slate-800 rounded-2xl p-6 hover:border-slate-700 transition-colors">
        <div class="flex items-center justify-between mb-3">
            <p class="text-sm text-slate-500">{{ __('News') }}</p>
            <div class="w-10 h-10 rounded-xl bg-amber-500/10 flex items-center justify-center"><i class="fa-solid fa-newspaper text-amber-400"></i></div>
        </div>
        <p class="text-3xl font-bold">{{ $stats['news'] }}</p>
        <p class="text-xs text-emerald-400 mt-2"><i class="fa-solid fa-circle-check mr-1"></i>{{ $stats['published_news'] }} {{ __('published') }}</p>
    </div>
    <div class="bg-slate-900 border border-slate-800 rounded-2xl p-6 hover:border-slate-700 transition-colors">
        <div class="flex items-center justify-between mb-3">
            <p class="text-sm text-slate-500">{{ __('Matches') }}</p>
            <div class="w-10 h-10 rounded-xl bg-emerald-500/10 flex items-center justify-center"><i class="fa-solid fa-futbol text-emerald-400"></i></div>
        </div>
        <p class="text-3xl font-bold">{{ $stats['matches'] }}</p>
        @if($stats['live_matches'] > 0)
        <p class="text-xs text-red-400 mt-2"><span class="w-1.5 h-1.5 bg-red-500 rounded-full inline-block animate-pulse mr-1"></span>{{ $stats['live_matches'] }} {{ __('live now') }}</p>
        @else
        <p class="text-xs text-slate-500 mt-2">{{ __('No live matches') }}</p>
        @endif
    </div>
    <div class="bg-slate-900 border border-slate-800 rounded-2xl p-6 hover:border-slate-700 transition-colors">
        <div class="flex items-center justify-between mb-3">
            <p class="text-sm text-slate-500">{{ __('Languages') }}</p>
            <div class="w-10 h-10 rounded-xl bg-purple-500/10 flex items-center justify-center"><i class="fa-solid fa-globe text-purple-400"></i></div>
        </div>
        <p class="text-3xl font-bold">{{ $stats['languages'] }}</p>
        <p class="text-xs text-slate-500 mt-2"><i class="fa-solid fa-trophy mr-1"></i>{{ $stats['sports_categories'] }} {{ __('sports') }}</p>
    </div>
</div>

{{-- AI tarjima holati --}}
<div class="bg-slate-900 border border-slate-800 rounded-2xl p-6 mb-6" data-widget="ai-translation">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
        <h3 class="font-semibold flex items-center gap-2"><i class="fa-solid fa-language text-purple-400"></i> {{ __('AI translation') }}
            <span class="text-xs font-normal text-slate-500 break-all">{{ $translation['driver'] }}</span></h3>
        @php [$aiColor, $aiLabel] = match($translation['state']) {
            'on' => ['bg-emerald-500/20 text-emerald-400', __('Enabled')],
            'off' => ['bg-slate-700 text-slate-300', __('Disabled')],
            default => ['bg-red-500/20 text-red-400', __('Not configured: key or address is missing')],
        }; @endphp
        <span class="px-2 py-1 rounded text-xs {{ $aiColor }}">{{ $aiLabel }}</span>
    </div>
    <dl class="grid grid-cols-2 sm:grid-cols-5 gap-4 text-sm">
        <div>
            <dt class="text-slate-500 text-xs">{{ __('Today') }}</dt>
            <dd class="text-xl font-bold tabular-nums">{{ $translation['today'] }}</dd>
        </div>
        @foreach(['pending' => __('Waiting'), 'processing' => __('In progress'), 'completed' => __('Translated'), 'failed' => __('Failed')] as $status => $label)
        <div>
            <dt class="text-slate-500 text-xs">{{ $label }}</dt>
            <dd class="text-xl font-bold tabular-nums {{ $status === 'failed' && ($translation['counts'][$status] ?? 0) ? 'text-red-400' : '' }}">{{ $translation['counts'][$status] ?? 0 }}</dd>
        </div>
        @endforeach
    </dl>
    @if($translation['last'])
    <p class="text-xs text-slate-500 mt-3">{{ __('Last translation') }}: {{ $translation['last']->format('Y-m-d H:i') }} UTC</p>
    @endif
    @foreach($translation['errors'] as $import)
    <p class="text-xs text-red-300 mt-2 break-words">#{{ $import->id }} {{ Str::limit($import->source_title, 60) }} — {{ Str::limit($import->error_message, 160) }}</p>
    @endforeach
</div>

{{-- Ko'rish statistikasi --}}
<div class="grid lg:grid-cols-2 gap-6 mb-6">
    <div class="bg-slate-900 border border-slate-800 rounded-2xl p-6" data-widget="viewing-stats">
        <h3 class="font-semibold mb-4 flex items-center gap-2">
            <i class="fa-solid fa-chart-line text-blue-400"></i> {{ __('Viewing Statistics') }}
        </h3>
        <table class="w-full text-sm">
            <thead>
                <tr class="text-xs text-slate-500">
                    <th></th>
                    <th class="text-right font-medium pb-2">{{ __('Last 24 hours') }}</th>
                    <th class="text-right font-medium pb-2">{{ __('Last 7 days') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-800">
                @foreach([
                    'page_views' => __('Player page views'),
                    'stream_plays' => __('Stream starts'),
                    'stream_errors' => __('Stream errors'),
                ] as $column => $label)
                <tr>
                    <td class="py-2.5 text-slate-400">{{ $label }}</td>
                    <td class="py-2.5 text-right font-semibold tabular-nums">{{ number_format($viewing['day']->$column) }}</td>
                    <td class="py-2.5 text-right font-semibold tabular-nums">{{ number_format($viewing['week']->$column) }}</td>
                </tr>
                @endforeach
                <tr>
                    <td class="py-2.5 text-slate-400">{{ __('Watch time (hours)') }}</td>
                    <td class="py-2.5 text-right font-semibold tabular-nums">{{ number_format($viewing['day']->watch_seconds / 3600, 1) }}</td>
                    <td class="py-2.5 text-right font-semibold tabular-nums">{{ number_format($viewing['week']->watch_seconds / 3600, 1) }}</td>
                </tr>
            </tbody>
        </table>
    </div>

    <div class="bg-slate-900 border border-slate-800 rounded-2xl p-6" data-widget="top-channels">
        <h3 class="font-semibold mb-4 flex items-center gap-2">
            <i class="fa-solid fa-ranking-star text-amber-400"></i> {{ __('Most watched channels') }}
            <span class="text-xs font-normal text-slate-500">{{ __('Last 7 days') }}</span>
        </h3>
        @if($topChannels->isNotEmpty())
        <table class="w-full text-sm">
            <thead>
                <tr class="text-xs text-slate-500">
                    <th class="text-left font-medium pb-2">{{ __('Channel') }}</th>
                    <th class="text-right font-medium pb-2">{{ __('Stream starts') }}</th>
                    <th class="text-right font-medium pb-2">{{ __('Watch time (hours)') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-800">
                @foreach($topChannels as $channel)
                <tr>
                    <td class="py-2.5 text-slate-300">{{ $channel->name }}</td>
                    <td class="py-2.5 text-right tabular-nums">{{ number_format($channel->stream_plays) }}</td>
                    <td class="py-2.5 text-right font-semibold tabular-nums">{{ number_format($channel->watch_seconds / 3600, 1) }}</td>
                </tr>
                @endforeach
            </tbody>
        </table>
        @else
        <p class="text-sm text-slate-500">{{ __('No viewing data yet.') }}</p>
        @endif
    </div>
</div>

{{-- Stream Health Overview --}}
<div class="bg-slate-900 border border-slate-800 rounded-2xl p-6 mb-6">
    <h3 class="font-semibold mb-4 flex items-center gap-2">
        <i class="fa-solid fa-heart-pulse text-red-400"></i> {{ __('Stream Health Overview') }}
    </h3>

    {{-- Health Status Bar --}}
    @if($streamHealth['total_active'] > 0)
    <div class="flex items-center gap-6 mb-5">
        <div class="flex items-center gap-2">
            <span class="w-3 h-3 rounded-full bg-emerald-500"></span>
            <span class="text-sm text-slate-400">{{ __('Online') }} <strong class="text-white">{{ $streamHealth['online'] }}</strong></span>
        </div>
        <div class="flex items-center gap-2">
            <span class="w-3 h-3 rounded-full bg-red-500"></span>
            <span class="text-sm text-slate-400">{{ __('Offline') }} <strong class="text-white">{{ $streamHealth['offline'] }}</strong></span>
        </div>
        <div class="flex items-center gap-2">
            <span class="w-3 h-3 rounded-full bg-slate-600"></span>
            <span class="text-sm text-slate-400">{{ __('Not Checked') }} <strong class="text-white">{{ $streamHealth['unchecked'] }}</strong></span>
        </div>
    </div>

    {{-- Visual Bar --}}
    <div class="w-full h-3 rounded-full bg-slate-800 overflow-hidden flex">
        @php
            $total = $streamHealth['total_active'] ?: 1;
            $onlinePct = ($streamHealth['online'] / $total) * 100;
            $offlinePct = ($streamHealth['offline'] / $total) * 100;
        @endphp
        <div class="h-full bg-emerald-500 transition-all" style="width: {{ $onlinePct }}%"></div>
        <div class="h-full bg-red-500 transition-all" style="width: {{ $offlinePct }}%"></div>
    </div>
    <p class="text-xs text-slate-500 mt-2">
        @if($streamHealth['total_active'] > 0)
            {{ round($onlinePct) }}% {{ __('streams healthy') }}
        @endif
    </p>
    @else
    <p class="text-sm text-slate-500">{{ __('No active streams to monitor.') }}</p>
    @endif
</div>

<div class="grid lg:grid-cols-2 gap-6 mb-6">
    {{-- Failed Streams Table --}}
    <div class="bg-slate-900 border border-slate-800 rounded-2xl p-6">
        <h3 class="font-semibold mb-4 flex items-center gap-2">
            <i class="fa-solid fa-triangle-exclamation text-amber-400"></i> {{ __('Failed Streams') }}
        </h3>
        @if($failedStreams->isNotEmpty())
        <div class="space-y-2 max-h-64 overflow-y-auto">
            @foreach($failedStreams as $stream)
            <div class="flex items-center gap-3 px-3 py-2.5 rounded-xl bg-red-500/5 border border-red-500/10">
                <span class="w-2 h-2 rounded-full bg-red-500 flex-shrink-0"></span>
                <div class="flex-1 min-w-0">
                    <p class="text-sm font-medium truncate">{{ $stream->label }}</p>
                    <p class="text-xs text-slate-500 truncate">{{ $stream->channel?->name ?? __('No channel') }}</p>
                </div>
                <div class="text-right flex-shrink-0">
                    <p class="text-xs text-red-400 font-mono">{{ $stream->fail_count }}x {{ __('failed') }}</p>
                    @if($stream->response_code)
                    <p class="text-[10px] text-slate-600">HTTP {{ $stream->response_code }}</p>
                    @endif
                </div>
            </div>
            @endforeach
        </div>
        @else
        <div class="text-center py-6">
            <i class="fa-solid fa-circle-check text-2xl text-emerald-500 mb-2"></i>
            <p class="text-sm text-slate-400">{{ __('All streams healthy') }}</p>
        </div>
        @endif
    </div>

    {{-- Quick Actions --}}
    <div class="bg-slate-900 border border-slate-800 rounded-2xl p-6">
        <h3 class="font-semibold mb-4 flex items-center gap-2"><i class="fa-solid fa-bolt text-amber-400"></i> {{ __('Quick Actions') }}</h3>
        <div class="space-y-2">
            <a href="{{ route('admin.news.create') }}" class="flex items-center gap-3 px-4 py-3 rounded-xl bg-slate-800 hover:bg-slate-700 transition-colors text-sm">
                <i class="fa-solid fa-plus w-5 text-center text-red-400"></i> {{ __('Create New Article') }}
            </a>
            <a href="{{ route('admin.channels.create') }}" class="flex items-center gap-3 px-4 py-3 rounded-xl bg-slate-800 hover:bg-slate-700 transition-colors text-sm">
                <i class="fa-solid fa-plus w-5 text-center text-red-400"></i> {{ __('Add New Channel') }}
            </a>
            <a href="{{ route('admin.matches.create') }}" class="flex items-center gap-3 px-4 py-3 rounded-xl bg-slate-800 hover:bg-slate-700 transition-colors text-sm">
                <i class="fa-solid fa-plus w-5 text-center text-red-400"></i> {{ __('Add New Match') }}
            </a>
            <a href="{{ route('admin.languages.create') }}" class="flex items-center gap-3 px-4 py-3 rounded-xl bg-slate-800 hover:bg-slate-700 transition-colors text-sm">
                <i class="fa-solid fa-plus w-5 text-center text-red-400"></i> {{ __('Add New Language') }}
            </a>
        </div>
    </div>
</div>

{{-- System Info --}}
<div class="bg-slate-900 border border-slate-800 rounded-2xl p-6">
    <h3 class="font-semibold mb-4 flex items-center gap-2"><i class="fa-solid fa-server text-slate-400"></i> {{ __('System Info') }}</h3>
    <dl class="grid sm:grid-cols-2 lg:grid-cols-5 gap-4 text-sm">
        <div class="flex justify-between sm:flex-col sm:gap-1">
            <dt class="text-slate-500">{{ __('Laravel') }}</dt>
            <dd class="font-medium">{{ app()->version() }}</dd>
        </div>
        <div class="flex justify-between sm:flex-col sm:gap-1">
            <dt class="text-slate-500">{{ __('PHP') }}</dt>
            <dd class="font-medium">{{ phpversion() }}</dd>
        </div>
        <div class="flex justify-between sm:flex-col sm:gap-1">
            <dt class="text-slate-500">{{ __('Environment') }}</dt>
            <dd class="font-medium">{{ app()->environment() }}</dd>
        </div>
        <div class="flex justify-between sm:flex-col sm:gap-1">
            <dt class="text-slate-500">{{ __('Cache') }}</dt>
            <dd class="font-medium">{{ config('cache.default') }}</dd>
        </div>
        <div class="flex justify-between sm:flex-col sm:gap-1">
            <dt class="text-slate-500">{{ __('Queue') }}</dt>
            <dd class="font-medium">{{ config('queue.default') }}</dd>
        </div>
    </dl>
</div>

@endsection
