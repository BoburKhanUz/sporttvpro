@if ($paginator->hasPages())
<nav role="navigation" aria-label="{{ __('Pagination Navigation') }}" class="flex items-center justify-between">
    {{-- Mobile --}}
    <div class="flex flex-1 justify-between sm:hidden">
        @if ($paginator->onFirstPage())
            <span class="inline-flex items-center gap-2 px-4 py-2.5 text-sm font-medium text-slate-500 bg-slate-800/50 border border-slate-700 rounded-xl cursor-not-allowed">
                <i class="fa-solid fa-chevron-left rtl:rotate-180 text-xs"></i> {{ __('Previous') }}
            </span>
        @else
            <a href="{{ $paginator->previousPageUrl() }}" class="inline-flex items-center gap-2 px-4 py-2.5 text-sm font-medium text-slate-200 bg-slate-800 border border-slate-700 rounded-xl hover:bg-slate-700 transition-colors">
                <i class="fa-solid fa-chevron-left rtl:rotate-180 text-xs"></i> {{ __('Previous') }}
            </a>
        @endif

        @if ($paginator->hasMorePages())
            <a href="{{ $paginator->nextPageUrl() }}" class="inline-flex items-center gap-2 px-4 py-2.5 text-sm font-medium text-slate-200 bg-slate-800 border border-slate-700 rounded-xl hover:bg-slate-700 transition-colors">
                {{ __('Next') }} <i class="fa-solid fa-chevron-right rtl:rotate-180 text-xs"></i>
            </a>
        @else
            <span class="inline-flex items-center gap-2 px-4 py-2.5 text-sm font-medium text-slate-500 bg-slate-800/50 border border-slate-700 rounded-xl cursor-not-allowed">
                {{ __('Next') }} <i class="fa-solid fa-chevron-right rtl:rotate-180 text-xs"></i>
            </span>
        @endif
    </div>

    {{-- Desktop --}}
    <div class="hidden sm:flex sm:flex-1 sm:items-center sm:justify-between">
        <p class="text-sm text-slate-500">
            {{ __('Showing') }}
            @if ($paginator->firstItem())
                <span class="font-semibold text-slate-300">{{ $paginator->firstItem() }}</span>
                {{ __('to') }}
                <span class="font-semibold text-slate-300">{{ $paginator->lastItem() }}</span>
            @else
                {{ $paginator->count() }}
            @endif
            {{ __('of') }} <span class="font-semibold text-slate-300">{{ $paginator->total() }}</span> {{ __('results') }}
        </p>

        <span class="inline-flex items-center gap-1">
            @if ($paginator->onFirstPage())
                <span class="w-10 h-10 flex items-center justify-center rounded-xl text-slate-500 cursor-not-allowed"><i class="fa-solid fa-chevron-left rtl:rotate-180 text-xs"></i></span>
            @else
                <a href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="{{ __('Previous') }}" class="w-10 h-10 flex items-center justify-center rounded-xl text-slate-300 bg-slate-800 border border-slate-700 hover:bg-slate-700 hover:text-white transition-colors"><i class="fa-solid fa-chevron-left rtl:rotate-180 text-xs"></i></a>
            @endif

            @foreach ($elements as $element)
                @if (is_string($element))
                    <span class="w-10 h-10 flex items-center justify-center rounded-xl text-slate-500 text-sm">{{ $element }}</span>
                @endif
                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        @if ($page == $paginator->currentPage())
                            <span aria-current="page" class="w-10 h-10 flex items-center justify-center rounded-xl bg-red-600 text-white text-sm font-semibold shadow-lg shadow-red-600/20">{{ $page }}</span>
                        @else
                            <a href="{{ $url }}" class="w-10 h-10 flex items-center justify-center rounded-xl text-slate-300 bg-slate-800 border border-slate-700 hover:bg-slate-700 hover:text-white text-sm transition-colors">{{ $page }}</a>
                        @endif
                    @endforeach
                @endif
            @endforeach

            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="{{ __('Next') }}" class="w-10 h-10 flex items-center justify-center rounded-xl text-slate-300 bg-slate-800 border border-slate-700 hover:bg-slate-700 hover:text-white transition-colors"><i class="fa-solid fa-chevron-right rtl:rotate-180 text-xs"></i></a>
            @else
                <span class="w-10 h-10 flex items-center justify-center rounded-xl text-slate-500 cursor-not-allowed"><i class="fa-solid fa-chevron-right rtl:rotate-180 text-xs"></i></span>
            @endif
        </span>
    </div>
</nav>
@endif
