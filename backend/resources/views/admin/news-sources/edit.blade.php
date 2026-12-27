@extends('layouts.admin')

@section('title', 'Manbani tahrirlash')

@section('content')
<div class="max-w-3xl space-y-6">
    <div class="flex items-center gap-3">
        <a href="{{ route('admin.news-sources.index') }}"
           class="text-slate-500 hover:text-white transition-colors">
            <i class="fa-solid fa-arrow-left"></i>
        </a>
        <h1 class="text-2xl font-bold text-white">Manbani tahrirlash</h1>
    </div>

    <form method="POST" action="{{ route('admin.news-sources.update', $newsSource) }}"
          class="bg-slate-900/60 border border-slate-800 rounded-xl p-6">
        @csrf
        @method('PUT')
        @include('admin.news-sources._form')

        <div class="flex items-center gap-3 mt-6 pt-6 border-t border-slate-800">
            <button type="submit"
                    class="px-4 py-2 bg-red-600 hover:bg-red-700 text-white rounded-lg text-sm font-medium transition-colors">
                Saqlash
            </button>
            <a href="{{ route('admin.news-sources.index') }}"
               class="px-4 py-2 text-slate-400 hover:text-white text-sm transition-colors">
                Bekor qilish
            </a>
        </div>
    </form>
</div>
@endsection
