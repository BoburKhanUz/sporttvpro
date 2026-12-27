@props(['title', 'href' => null, 'link' => null])
{{-- Bosh sahifa bloklarining yagona sarlavhasi; slot — sarlavha yonidagi izoh. --}}
<div class="flex items-center justify-between gap-3 mb-4">
    <div class="flex items-center gap-3 min-w-0">
        <h2 class="flex items-center gap-2.5 text-lg md:text-xl font-bold text-white whitespace-nowrap">
            <span class="w-1 h-5 rounded-full bg-red-500" aria-hidden="true"></span>{{ $title }}
        </h2>
        {{ $slot }}
    </div>
    @if($href)
    <a href="{{ $href }}" class="flex-shrink-0 inline-flex items-center gap-1.5 text-xs font-medium text-slate-400 hover:text-red-400 transition-colors">
        {{ $link ?? __('View All') }} <i class="fa-solid fa-chevron-right text-[9px] rtl:rotate-180"></i>
    </a>
    @endif
</div>
