@extends('layouts.app')

@push('head')
<meta name="robots" content="noindex, nofollow">
@endpush

@section('content')
<div class="flex items-center justify-center py-20">
    <div class="text-center max-w-lg">
        <div class="w-24 h-24 bg-slate-800 rounded-2xl flex items-center justify-center mx-auto mb-8">
            <i class="fa-solid fa-triangle-exclamation text-4xl text-red-500"></i>
        </div>
        <h1 class="text-6xl font-bold text-gradient mb-4">404</h1>
        <p class="text-xl text-slate-400 mb-2">{{ __('Page Not Found') }}</p>
        <p class="text-slate-500 mb-8">{{ __("The page you're looking for doesn't exist or has been moved.") }}</p>
        <div class="flex items-center justify-center gap-4">
            <a href="{{ url('/' . app()->getLocale()) }}" class="btn-primary">
                <i class="fa-solid fa-house"></i> {{ __('Go Home') }}
            </a>
            <a href="{{ route('live.index', ['locale' => app()->getLocale()]) }}" class="btn-secondary">
                <i class="fa-solid fa-tower-broadcast"></i> {{ __('Live TV') }}
            </a>
        </div>
    </div>
</div>
@endsection
