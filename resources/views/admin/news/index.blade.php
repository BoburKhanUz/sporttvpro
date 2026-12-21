@extends('layouts.admin')
@section('title', __('News'))

@section('actions')
<a href="{{ route('admin.news.create') }}" class="inline-flex items-center gap-2 px-4 py-2 bg-red-600 hover:bg-red-700 text-white text-sm font-medium rounded-lg transition-colors">
    <i class="fa-solid fa-plus"></i> {{ __('Add News') }}
</a>
@endsection

@section('content')
<div class="bg-slate-900 border border-slate-800 rounded-2xl overflow-hidden">
    <table class="w-full text-sm">
        <thead class="bg-slate-800/50">
            <tr>
                <th class="px-6 py-3 text-left text-xs font-semibold text-slate-400 uppercase">{{ __('Article') }}</th>
                <th class="px-6 py-3 text-left text-xs font-semibold text-slate-400 uppercase">{{ __('Category') }}</th>
                <th class="px-6 py-3 text-left text-xs font-semibold text-slate-400 uppercase">{{ __('Sport') }}</th>
                <th class="px-6 py-3 text-left text-xs font-semibold text-slate-400 uppercase">{{ __('Tags') }}</th>
                <th class="px-6 py-3 text-left text-xs font-semibold text-slate-400 uppercase">{{ __('Status') }}</th>
                <th class="px-6 py-3 text-left text-xs font-semibold text-slate-400 uppercase">{{ __('Published') }}</th>
                <th class="px-6 py-3 text-right text-xs font-semibold text-slate-400 uppercase">{{ __('Actions') }}</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-800">
            @forelse($news as $item)
            @php $title = $item->translations->first()?->title ?? __('Untitled'); @endphp
            <tr class="hover:bg-slate-800/30">
                <td class="px-6 py-4">
                    <div class="flex items-center gap-3">
                        @if($item->image_path)
                        <img src="{{ asset('storage/' . $item->image_path) }}" alt="{{ $title }}" class="w-12 h-8 rounded-lg object-cover flex-shrink-0" loading="lazy">
                        @else
                        <div class="w-12 h-8 rounded-lg bg-slate-800 flex items-center justify-center flex-shrink-0">
                            <i class="fa-solid fa-image text-slate-600 text-xs"></i>
                        </div>
                        @endif
                        <div class="min-w-0">
                            <p class="font-semibold text-white truncate max-w-xs">{{ $title }}</p>
                            <p class="text-xs text-slate-500">#{{ $item->id }} @if($item->is_featured)<i class="fa-solid fa-star text-amber-400 ml-1"></i>@endif</p>
                        </div>
                    </div>
                </td>
                <td class="px-6 py-4 text-slate-300">{{ $item->category?->name ?? '—' }}</td>
                <td class="px-6 py-4 text-slate-400">{{ $item->sport?->name ?? '—' }}</td>
                <td class="px-6 py-4">
                    @forelse($item->tags as $tag)
                    <span class="inline-block px-1.5 py-0.5 bg-slate-800 text-slate-400 text-xs rounded mr-1 mb-1">{{ $tag->name }}</span>
                    @empty
                    <span class="text-slate-600">—</span>
                    @endforelse
                </td>
                <td class="px-6 py-4">
                    @php $statusColors = ['draft'=>'bg-slate-500/20 text-slate-400','ready'=>'bg-blue-500/20 text-blue-400','published'=>'bg-emerald-500/20 text-emerald-400','archived'=>'bg-amber-500/20 text-amber-400']; @endphp
                    <span class="px-2 py-1 rounded text-xs {{ $statusColors[$item->status] ?? '' }}">{{ ucfirst($item->status) }}</span>
                </td>
                <td class="px-6 py-4 text-xs text-slate-500">{{ $item->published_at?->format('Y-m-d H:i') ?? '—' }}</td>
                <td class="px-6 py-4 text-right">
                    <a href="{{ route('admin.news.edit', $item) }}" class="text-slate-400 hover:text-white">{{ __('Edit') }}</a>
                    <form action="{{ route('admin.news.destroy', $item) }}" method="POST" class="inline ml-3">
                        @csrf @method('DELETE')
                        <button type="submit" class="text-red-400 hover:text-red-300" onclick="return confirm('{{ __('Delete') }} &quot;{{ $title }}&quot;?')">{{ __('Delete') }}</button>
                    </form>
                </td>
            </tr>
            @empty
            <tr>
                <td colspan="7" class="px-6 py-16 text-center">
                    <div class="flex flex-col items-center gap-3">
                        <i class="fa-solid fa-newspaper text-4xl text-slate-700"></i>
                        <p class="text-slate-400 font-medium">{{ __('No news articles yet') }}</p>
                        <a href="{{ route('admin.news.create') }}" class="text-red-400 hover:text-red-300 text-sm">
                            <i class="fa-solid fa-plus"></i> {{ __('Create your first article') }}
                        </a>
                    </div>
                </td>
            </tr>
            @endforelse
        </tbody>
    </table>
</div>
@if($news->hasPages())
<div class="mt-4">{{ $news->links() }}</div>
@endif
@endsection
