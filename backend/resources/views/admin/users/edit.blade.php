@extends('layouts.admin')
@section('title', __('Edit User') . ' — ' . $user->name)

@section('actions')
<a href="{{ route('admin.users.index') }}" class="inline-flex items-center gap-2 px-4 py-2 bg-slate-800 hover:bg-slate-700 text-slate-300 text-sm font-medium rounded-lg transition-colors">
    <i class="fa-solid fa-arrow-left"></i> {{ __('Back') }}
</a>
@endsection

@section('content')

<form method="POST" action="{{ route('admin.users.update', $user) }}" class="max-w-2xl space-y-6">
    @csrf @method('PUT')

    {{-- User Header --}}
    <div class="bg-slate-900 border border-slate-800 rounded-2xl p-6">
        <div class="flex items-center gap-4 mb-6">
            <div class="w-14 h-14 rounded-full bg-gradient-to-br from-red-500 to-red-700 flex items-center justify-center text-white text-xl font-bold flex-shrink-0">
                {{ strtoupper(substr($user->name, 0, 1)) }}
            </div>
            <div>
                <h3 class="text-lg font-semibold text-white flex items-center gap-2">
                    {{ $user->name }}
                    @if($user->id === auth()->id())
                    <span class="px-2 py-0.5 bg-emerald-500/20 text-emerald-400 text-[10px] font-bold rounded-full uppercase">{{ __('You') }}</span>
                    @endif
                    @if($user->isBanned())
                    <span class="px-2 py-0.5 bg-red-500/20 text-red-400 text-[10px] font-bold rounded-full uppercase">{{ __('Banned') }}</span>
                    @endif
                </h3>
                <p class="text-sm text-slate-500">{{ $user->email }}</p>
            </div>
        </div>

        {{-- Info Bar --}}
        <div class="flex flex-wrap items-center gap-4 text-xs text-slate-500 pt-4 border-t border-slate-800">
            <span><i class="fa-regular fa-calendar mr-1"></i> {{ __('Joined') }} {{ $user->created_at->format('M d, Y') }}</span>
            @if($user->email_verified_at)
            <span class="text-emerald-400"><i class="fa-solid fa-circle-check mr-1"></i> {{ __('Verified') }}</span>
            @else
            <span class="text-amber-400"><i class="fa-solid fa-triangle-exclamation mr-1"></i> {{ __('Not verified') }}</span>
            @endif
            @if($user->last_active_at)
            <span><i class="fa-solid fa-clock mr-1"></i> {{ __('Last active') }} {{ $user->last_active_at->diffForHumans() }}</span>
            @endif
        </div>
    </div>

    {{-- Ban Alert --}}
    @if($user->isBanned())
    <div class="bg-red-500/10 border border-red-500/20 rounded-2xl p-4 flex items-center justify-between">
        <div>
            <p class="text-sm font-semibold text-red-400"><i class="fa-solid fa-ban mr-1"></i> {{ __('This user is banned') }}</p>
            @if($user->ban_reason)
            <p class="text-xs text-red-400/70 mt-1">{{ __('Reason') }}: {{ $user->ban_reason }}</p>
            @endif
            <p class="text-xs text-slate-500 mt-1">{{ __('Banned') }} {{ $user->banned_at?->diffForHumans() }}</p>
        </div>
        @if($user->id !== auth()->id())
        <button type="submit" form="unban-form" class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold rounded-lg transition-colors">
            <i class="fa-solid fa-unlock mr-1"></i> {{ __('Unban User') }}
        </button>
        @endif
    </div>
    @endif

    {{-- Basic Info --}}
    <div class="bg-slate-900 border border-slate-800 rounded-2xl p-6 space-y-6">
        <h3 class="text-base font-semibold text-slate-300 flex items-center gap-2">
            <i class="fa-solid fa-user-pen text-red-400"></i> {{ __('Basic Information') }}
        </h3>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            {{-- Name --}}
            <div>
                <label for="name" class="block text-sm font-medium text-slate-400 mb-1.5">{{ __('Name') }} <span class="text-red-500">*</span></label>
                <input type="text" id="name" name="name" value="{{ old('name', $user->name) }}" required
                       class="w-full px-4 py-2.5 bg-slate-800 border border-slate-700 rounded-xl text-white placeholder-slate-500 focus:border-red-500 focus:ring-1 focus:ring-red-500 outline-none transition-colors">
                @error('name') <p class="text-red-400 text-xs mt-1">{{ $message }}</p> @enderror
            </div>

            {{-- Username --}}
            <div>
                <label for="username" class="block text-sm font-medium text-slate-400 mb-1.5">{{ __('Username') }}</label>
                <input type="text" id="username" name="username" value="{{ old('username', $user->username) }}"
                       class="w-full px-4 py-2.5 bg-slate-800 border border-slate-700 rounded-xl text-white placeholder-slate-500 focus:border-red-500 focus:ring-1 focus:ring-red-500 outline-none transition-colors"
                       placeholder="username">
                @error('username') <p class="text-red-400 text-xs mt-1">{{ $message }}</p> @enderror
            </div>
        </div>

        {{-- Email --}}
        <div>
            <label for="email" class="block text-sm font-medium text-slate-400 mb-1.5">{{ __('Email') }} <span class="text-red-500">*</span></label>
            <input type="email" id="email" name="email" value="{{ old('email', $user->email) }}" required
                   class="w-full px-4 py-2.5 bg-slate-800 border border-slate-700 rounded-xl text-white placeholder-slate-500 focus:border-red-500 focus:ring-1 focus:ring-red-500 outline-none transition-colors">
            @error('email') <p class="text-red-400 text-xs mt-1">{{ $message }}</p> @enderror
        </div>

        {{-- Bio --}}
        <div>
            <label for="bio" class="block text-sm font-medium text-slate-400 mb-1.5">{{ __('Bio') }}</label>
            <textarea id="bio" name="bio" rows="3"
                      class="w-full px-4 py-2.5 bg-slate-800 border border-slate-700 rounded-xl text-white placeholder-slate-500 focus:border-red-500 focus:ring-1 focus:ring-red-500 outline-none transition-colors resize-none"
                      placeholder="{{ __('Short bio...') }}">{{ old('bio', $user->bio) }}</textarea>
            @error('bio') <p class="text-red-400 text-xs mt-1">{{ $message }}</p> @enderror
        </div>
    </div>

    {{-- Roles & Access --}}
    <div class="bg-slate-900 border border-slate-800 rounded-2xl p-6 space-y-6">
        <h3 class="text-base font-semibold text-slate-300 flex items-center gap-2">
            <i class="fa-solid fa-shield-halved text-purple-400"></i> {{ __('Roles & Access') }}
        </h3>

        {{-- Status --}}
        <div>
            <label for="status" class="block text-sm font-medium text-slate-400 mb-1.5">{{ __('Status') }}</label>
            <select id="status" name="status"
                    class="w-full px-4 py-2.5 bg-slate-800 border border-slate-700 rounded-xl text-white focus:border-red-500 focus:ring-1 focus:ring-red-500 outline-none transition-colors">
                <option value="active" {{ old('status', $user->status ?? 'active') === 'active' ? 'selected' : '' }}>{{ __('Active') }}</option>
                <option value="inactive" {{ old('status', $user->status) === 'inactive' ? 'selected' : '' }}>{{ __('Inactive') }}</option>
            </select>
        </div>

        {{-- Admin Toggle --}}
        <div class="flex items-center gap-3">
            <label class="relative inline-flex items-center cursor-pointer">
                <input type="hidden" name="is_admin" value="0">
                <input type="checkbox" name="is_admin" value="1" {{ old('is_admin', $user->is_admin) ? 'checked' : '' }}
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
                           {{ in_array($role->id, old('roles', $user->roles->pluck('id')->toArray())) ? 'checked' : '' }}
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

    {{-- Password Change --}}
    <div class="bg-slate-900 border border-slate-800 rounded-2xl p-6 space-y-6">
        <h3 class="text-base font-semibold text-slate-300 flex items-center gap-2">
            <i class="fa-solid fa-key text-amber-400"></i> {{ __('Change Password') }}
            <span class="text-xs text-slate-500 font-normal ml-1">— {{ __('leave blank to keep current') }}</span>
        </h3>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <div>
                <label for="password" class="block text-sm font-medium text-slate-400 mb-1.5">{{ __('New Password') }}</label>
                <input type="password" id="password" name="password"
                       class="w-full px-4 py-2.5 bg-slate-800 border border-slate-700 rounded-xl text-white placeholder-slate-500 focus:border-red-500 focus:ring-1 focus:ring-red-500 outline-none transition-colors"
                       placeholder="{{ __('Minimum 6 characters') }}">
                @error('password') <p class="text-red-400 text-xs mt-1">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="password_confirmation" class="block text-sm font-medium text-slate-400 mb-1.5">{{ __('Confirm New Password') }}</label>
                <input type="password" id="password_confirmation" name="password_confirmation"
                       class="w-full px-4 py-2.5 bg-slate-800 border border-slate-700 rounded-xl text-white placeholder-slate-500 focus:border-red-500 focus:ring-1 focus:ring-red-500 outline-none transition-colors"
                       placeholder="{{ __('Repeat new password') }}">
            </div>
        </div>
    </div>

    {{-- Ban Section --}}
    @if($user->id !== auth()->id() && !$user->isBanned())
    <div class="bg-slate-900 border border-red-500/20 rounded-2xl p-6" x-data="{ showBan: false }">
        <button type="button" @click="showBan = !showBan" class="flex items-center gap-2 text-sm font-medium text-red-400 hover:text-red-300 transition-colors">
            <i class="fa-solid fa-ban"></i> {{ __('Ban User') }}
            <i class="fa-solid fa-chevron-down text-[10px] transition-transform" :class="showBan && 'rotate-180'"></i>
        </button>
        <div x-show="showBan" x-cloak class="mt-4 pt-4 border-t border-slate-800">
            <p class="text-xs text-slate-500 mb-3">{{ __('Banning will prevent this user from accessing the platform.') }}</p>
            <div class="flex items-end gap-3">
                <div class="flex-1">
                    <label class="block text-xs font-medium text-slate-400 mb-1">{{ __('Ban Reason') }}</label>
                    <input type="text" form="ban-form" name="ban_reason" placeholder="{{ __('Reason for banning...') }}"
                           class="w-full px-3 py-2 bg-slate-800 border border-slate-700 rounded-lg text-sm text-white placeholder-slate-500 focus:border-red-500 outline-none">
                </div>
                <button type="submit" form="ban-form" class="px-4 py-2 bg-red-600 hover:bg-red-700 text-white text-xs font-semibold rounded-lg transition-colors whitespace-nowrap"
                        onclick="return confirm({{ Js::from(__('Are you sure you want to ban this user?')) }})">
                    <i class="fa-solid fa-ban mr-1"></i> {{ __('Ban Now') }}
                </button>
            </div>
        </div>
    </div>
    @endif

    {{-- Actions --}}
    <div class="flex items-center gap-3">
        <button type="submit" class="inline-flex items-center gap-2 px-6 py-2.5 bg-red-600 hover:bg-red-700 text-white text-sm font-semibold rounded-xl transition-colors shadow-lg shadow-red-600/20">
            <i class="fa-solid fa-check"></i> {{ __('Save Changes') }}
        </button>
        <a href="{{ route('admin.users.index') }}" class="px-6 py-2.5 text-slate-400 hover:text-slate-200 text-sm transition-colors">
            {{ __('Cancel') }}
        </a>
    </div>
</form>

{{-- Ban/unban formalari asosiy formadan TASHQARIDA: ichma-ich <form> da brauzer
     tashqi formani erta yopadi va "Save" tugmasi hech narsa yubormaydi. --}}
@if($user->id !== auth()->id() && $user->isBanned())
<form id="unban-form" method="POST" action="{{ route('admin.users.unban', $user) }}">
    @csrf
</form>
@endif
@if($user->id !== auth()->id() && !$user->isBanned())
<form id="ban-form" method="POST" action="{{ route('admin.users.ban', $user) }}">
    @csrf
</form>
@endif

@endsection
