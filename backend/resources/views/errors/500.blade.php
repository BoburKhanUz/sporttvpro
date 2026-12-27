@extends('layouts.app')

@push('head')
<meta name="robots" content="noindex, nofollow">
@endpush

@section('content')
<div class="flex items-center justify-center py-20">
    <div class="text-center max-w-lg">
        <div class="w-24 h-24 bg-slate-800 rounded-2xl flex items-center justify-center mx-auto mb-8">
            <i class="fa-solid fa-server text-4xl text-red-500"></i>
        </div>
        <h1 class="text-6xl font-bold text-gradient mb-4">500</h1>
        <p class="text-xl text-slate-400 mb-2">{{ __('Server Error') }}</p>
        <p class="text-slate-500 mb-8">{{ __('Something went wrong on our end. Please try again later.') }}</p>
        <a href="{{ url('/' . app()->getLocale()) }}" class="btn-primary">
            <i class="fa-solid fa-house"></i> {{ __('Go Home') }}
        </a>
    </div>
</div>
@endsection
