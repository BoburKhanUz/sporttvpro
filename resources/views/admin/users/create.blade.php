@extends('layouts.admin')
@section('title', __('Add User'))

@section('actions')
<a href="{{ route('admin.users.index') }}" class="inline-flex items-center gap-2 px-4 py-2 bg-slate-800 hover:bg-slate-700 text-slate-300 text-sm font-medium rounded-lg transition-colors">
    <i class="fa-solid fa-arrow-left"></i> {{ __('Back') }}
</a>
@endsection

@section('content')

<form method="POST" action="{{ route('admin.users.store') }}" class="max-w-2xl space-y-6">
    @csrf

    {{-- Basic Info --}}
    <div class="bg-slate-900 border border-slate-800 rounded-2xl p-6 space-y-6">
        <h3 class="text-base font-semibold text-slate-300 flex items-center gap-2">
            <i class="fa-solid fa-user-plus text-red-400"></i> {{ __('New User') }}
        </h3>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            {{-- Name --}}
            <div>
                <label for="name" class="block text-sm font-medium text-slate-400 mb-1.5">{{ __('Name') }} <span class="text-red-500">*</span></label>
                <input type="text" id="name" name="name" value="{{ old('name') }}" required
                       class="w-full px-4 py-2.5 bg-slate-800 border border-slate-700 rounded-xl text-white placeholder-slate-500 focus:border-red-500 focus:ring-1 focus:ring-red-500 outline-none transition-colors"
                       placeholder="{{ __('Full name') }}">
                @error('name') <p class="text-red-400 text-xs mt-1">{{ $message }}</p> @enderror
            </div>

            {{-- Username --}}
            <div>
                <label for="username" class="block text-sm font-medium text-slate-400 mb-1.5">{{ __('Username') }}</label>
                <input type="text" id="username" name="username" value="{{ old('username') }}"
                       class="w-full px-4 py-2.5 bg-slate-800 border border-slate-700 rounded-xl text-white placeholder-slate-500 focus:border-red-500 focus:ring-1 focus:ring-red-500 outline-none transition-colors"
                       placeholder="username">
                @error('username') <p class="text-red-400 text-xs mt-1">{{ $message }}</p> @enderror
            </div>
        </div>

        {{-- Email --}}
        <div>
            <label for="email" class="block text-sm font-medium text-slate-400 mb-1.5">{{ __('Email') }} <span class="text-red-500">*</span></label>
            <input type="email" id="email" name="email" value="{{ old('email') }}" required
                   class="w-full px-4 py-2.5 bg-slate-800 border border-slate-700 rounded-xl text-white placeholder-slate-500 focus:border-red-500 focus:ring-1 focus:ring-red-500 outline-none transition-colors"
                   placeholder="user@example.com">
            @error('email') <p class="text-red-400 text-xs mt-1">{{ $message }}</p> @enderror
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            {{-- Password --}}
            <div>
                <label for="password" class="block text-sm font-medium text-slate-400 mb-1.5">{{ __('Password') }} <span class="text-red-500">*</span></label>
                <input type="password" id="password" name="password" required
                       class="w-full px-4 py-2.5 bg-slate-800 border border-slate-700 rounded-xl text-white placeholder-slate-500 focus:border-red-500 focus:ring-1 focus:ring-red-500 outline-none transition-colors"
                       placeholder="{{ __('Minimum 6 characters') }}">
                @error('password') <p class="text-red-400 text-xs mt-1">{{ $message }}</p> @enderror
            </div>

            {{-- Confirm Password --}}
            <div>
                <label for="password_confirmation" class="block text-sm font-medium text-slate-400 mb-1.5">{{ __('Confirm Password') }} <span class="text-red-500">*</span></label>
                <input type="password" id="password_confirmation" name="password_confirmation" required
                       class="w-full px-4 py-2.5 bg-slate-800 border border-slate-700 rounded-xl text-white placeholder-slate-500 focus:border-red-500 focus:ring-1 focus:ring-red-500 outline-none transition-colors"
                       placeholder="{{ __('Repeat password') }}">
            </div>
        </div>
    </div>

    {{-- Roles & Permissions --}}
    <div class="bg-slate-900 border border-slate-800 rounded-2xl p-6 space-y-6">
        <h3 class="text-base font-semibold text-slate-300 flex items-center gap-2">
            <i class="fa-solid fa-shield-halved text-purple-400"></i> {{ __('Roles & Access') }}
        </h3>

        {{-- Status --}}
        <div>
            <label for="status" class="block text-sm font-medium text-slate-400 mb-1.5">{{ __('Status') }}</label>
            <select id="status" name="status"
                    class="w-full px-4 py-2.5 bg-slate-800 border border-slate-700 rounded-xl text-white focus:border-red-500 focus:ring-1 focus:ring-red-500 outline-none transition-colors">
                <option value="active" {{ old('status', 'active') === 'active' ? 'selected' : '' }}>{{ __('Active') }}</option>
                <option value="inactive" {{ old('status') === 'inactive' ? 'selected' : '' }}>{{ __('Inactive') }}</option>
            </select>
        </div>

        {{-- Admin Toggle --}}
        <div class="flex items-center gap-3">
            <label class="relative inline-flex items-center cursor-pointer">
                <input type="hidden" name="is_admin" value="0">
                <input type="checkbox" name="is_admin" value="1" {{ old('is_admin') ? 'checked' : '' }}
                       class="sr-only peer">
                <div class="w-10 h-5 bg-slate-700 peer-focus:ring-2 peer-focus:ring-red-500/50 rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:bg-red-600"></div>
            </label>
            <div>
                <p class="text-sm font-medium text-slate-300">{{ __('Super Admin') }}</p>
                <p class="text-xs text-slate-500">{{ __('Full access to all admin features') }}</p>
            </div>
        </div>

        {{-- Roles --}}
        <div>
            <label class="block text-sm font-medium text-slate-400 mb-2">{{ __('Roles') }}</label>
            <div class="grid grid-cols-2 gap-3">
                @foreach($roles as $role)
                <label class="flex items-center gap-3 px-4 py-3 bg-slate-800 border border-slate-700 rounded-xl cursor-pointer hover:border-slate-600 transition-colors has-[:checked]:border-red-500/50 has-[:checked]:bg-red-500/5">
                    <input type="checkbox" name="roles[]" value="{{ $role->id }}"
                           {{ in_array($role->id, old('roles', [])) ? 'checked' : '' }}
                           class="w-4 h-4 rounded border-slate-600 text-red-600 focus:ring-red-500 bg-slate-700">
                    <div>
                        <p class="text-sm font-medium text-white">{{ $role->name }}</p>
                        @if($role->description)
                        <p class="text-[11px] text-slate-500">{{ $role->description }}</p>
                        @endif
                    </div>
                </label>
                @endforeach
            </div>
        </div>
    </div>

    {{-- Actions --}}
    <div class="flex items-center gap-3">
        <button type="submit" class="inline-flex items-center gap-2 px-6 py-2.5 bg-red-600 hover:bg-red-700 text-white text-sm font-semibold rounded-xl transition-colors shadow-lg shadow-red-600/20">
            <i class="fa-solid fa-check"></i> {{ __('Create User') }}
        </button>
        <a href="{{ route('admin.users.index') }}" class="px-6 py-2.5 text-slate-400 hover:text-slate-200 text-sm transition-colors">
            {{ __('Cancel') }}
        </a>
    </div>
</form>

@endsection
