@extends('layouts.admin')
@section('title', __('Users'))

@section('actions')
<a href="{{ route('admin.users.create') }}" class="inline-flex items-center gap-2 px-4 py-2 bg-red-600 hover:bg-red-700 text-white text-sm font-medium rounded-lg transition-colors">
    <i class="fa-solid fa-plus"></i> {{ __('Add User') }}
</a>
@endsection

@section('content')

{{-- Search & Filters --}}
<div class="mb-6">
    <form method="GET" action="{{ route('admin.users.index') }}" class="flex flex-wrap items-center gap-3">
        <div class="relative flex-1 min-w-[200px] max-w-sm">
            <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-slate-500 text-sm"></i>
            <input type="text" name="search" value="{{ request('search') }}" placeholder="{{ __('Search name, email, username...') }}"
                   class="w-full pl-10 pr-4 py-2.5 bg-slate-900 border border-slate-800 rounded-xl text-sm text-white placeholder-slate-500 focus:border-red-500 focus:ring-1 focus:ring-red-500 outline-none transition-colors">
        </div>
        <select name="role" class="px-3 py-2.5 bg-slate-900 border border-slate-800 rounded-xl text-sm text-slate-300 focus:border-red-500 outline-none">
            <option value="">{{ __('All Roles') }}</option>
            @foreach($roles as $role)
            <option value="{{ $role->slug }}" {{ request('role') === $role->slug ? 'selected' : '' }}>{{ $role->name }}</option>
            @endforeach
        </select>
        <select name="status" class="px-3 py-2.5 bg-slate-900 border border-slate-800 rounded-xl text-sm text-slate-300 focus:border-red-500 outline-none">
            <option value="">{{ __('All Status') }}</option>
            <option value="active" {{ request('status') === 'active' ? 'selected' : '' }}>{{ __('Active') }}</option>
            <option value="inactive" {{ request('status') === 'inactive' ? 'selected' : '' }}>{{ __('Inactive') }}</option>
            <option value="banned" {{ request('status') === 'banned' ? 'selected' : '' }}>{{ __('Banned') }}</option>
        </select>
        <button type="submit" class="px-4 py-2.5 bg-slate-800 hover:bg-slate-700 text-slate-300 text-sm font-medium rounded-xl transition-colors">
            {{ __('Filter') }}
        </button>
        @if(request()->hasAny(['search', 'role', 'status']))
        <a href="{{ route('admin.users.index') }}" class="px-4 py-2.5 text-slate-500 hover:text-slate-300 text-sm transition-colors">
            {{ __('Clear') }}
        </a>
        @endif
    </form>
</div>

<div class="bg-slate-900 border border-slate-800 rounded-2xl overflow-x-auto">
    <table class="w-full text-sm">
        <thead class="bg-slate-800/50">
            <tr>
                <th class="px-6 py-3 text-left text-xs font-semibold text-slate-400 uppercase">{{ __('User') }}</th>
                <th class="px-6 py-3 text-left text-xs font-semibold text-slate-400 uppercase">{{ __('Roles') }}</th>
                <th class="px-6 py-3 text-left text-xs font-semibold text-slate-400 uppercase">{{ __('Status') }}</th>
                <th class="px-6 py-3 text-left text-xs font-semibold text-slate-400 uppercase">{{ __('Joined') }}</th>
                <th class="px-6 py-3 text-right text-xs font-semibold text-slate-400 uppercase">{{ __('Actions') }}</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-800">
            @forelse($users as $user)
            <tr class="hover:bg-slate-800/30">
                {{-- User Info --}}
                <td class="px-6 py-4">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-full bg-gradient-to-br from-red-500 to-red-700 flex items-center justify-center text-white text-sm font-bold flex-shrink-0">
                            {{ strtoupper(substr($user->name, 0, 1)) }}
                        </div>
                        <div>
                            <p class="font-semibold text-white">{{ $user->name }}</p>
                            <p class="text-xs text-slate-500">{{ $user->email }}</p>
                            @if($user->username)
                            <p class="text-xs text-slate-600">{{ '@' . $user->username }}</p>
                            @endif
                        </div>
                        @if($user->id === auth()->id())
                        <span class="px-1.5 py-0.5 bg-emerald-500/20 text-emerald-400 text-[10px] font-bold rounded-full uppercase">{{ __('You') }}</span>
                        @endif
                        @if($user->is_admin)
                        <span class="px-1.5 py-0.5 bg-amber-500/20 text-amber-400 text-[10px] font-bold rounded-full uppercase">{{ __('Admin') }}</span>
                        @endif
                    </div>
                </td>

                {{-- Roles --}}
                <td class="px-6 py-4">
                    <div class="flex flex-wrap gap-1">
                        @forelse($user->roles as $role)
                        @php
                            $colors = match($role->slug) {
                                'admin' => 'bg-red-500/20 text-red-400',
                                'moderator' => 'bg-purple-500/20 text-purple-400',
                                'editor' => 'bg-blue-500/20 text-blue-400',
                                default => 'bg-slate-700 text-slate-400',
                            };
                        @endphp
                        <span class="px-2 py-0.5 {{ $colors }} text-[10px] font-semibold rounded-full uppercase">{{ $role->name }}</span>
                        @empty
                        <span class="text-xs text-slate-600">—</span>
                        @endforelse
                    </div>
                </td>

                {{-- Status --}}
                <td class="px-6 py-4">
                    @if($user->isBanned())
                    <span class="inline-flex items-center gap-1 px-2 py-1 bg-red-500/10 text-red-400 text-xs font-medium rounded-lg">
                        <i class="fa-solid fa-ban text-[10px]"></i> {{ __('Banned') }}
                    </span>
                    @if($user->ban_reason)
                    <p class="text-[10px] text-red-400/60 mt-0.5 max-w-[120px] truncate" title="{{ $user->ban_reason }}">{{ $user->ban_reason }}</p>
                    @endif
                    @elseif(($user->status ?? 'active') === 'active')
                    <span class="inline-flex items-center gap-1 px-2 py-1 bg-emerald-500/10 text-emerald-400 text-xs font-medium rounded-lg">
                        <i class="fa-solid fa-circle text-[6px]"></i> {{ __('Active') }}
                    </span>
                    @else
                    <span class="inline-flex items-center gap-1 px-2 py-1 bg-slate-700/50 text-slate-500 text-xs font-medium rounded-lg">
                        <i class="fa-solid fa-circle text-[6px]"></i> {{ __('Inactive') }}
                    </span>
                    @endif
                </td>

                {{-- Joined --}}
                <td class="px-6 py-4 text-slate-500 text-xs">
                    <span title="{{ $user->created_at->format('M d, Y H:i') }}">
                        {{ $user->created_at->diffForHumans() }}
                    </span>
                </td>

                {{-- Actions --}}
                <td class="px-6 py-4 text-right">
                    <div class="flex items-center justify-end gap-1.5">
                        <a href="{{ route('admin.users.edit', $user) }}"
                           class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-slate-800 hover:bg-slate-700 text-slate-300 text-xs font-medium rounded-lg transition-colors">
                            <i class="fa-solid fa-pen-to-square"></i> {{ __('Edit') }}
                        </a>

                        @if($user->id !== auth()->id())
                            @if($user->isBanned())
                            <form method="POST" action="{{ route('admin.users.unban', $user) }}">
                                @csrf
                                <button type="submit" class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-emerald-600/10 hover:bg-emerald-600 text-emerald-400 hover:text-white text-xs font-medium rounded-lg transition-all">
                                    <i class="fa-solid fa-unlock"></i> {{ __('Unban') }}
                                </button>
                            </form>
                            @else
                            <form method="POST" action="{{ route('admin.users.ban', $user) }}"
                                  onsubmit="return confirm({{ Js::from(__('Ban this user?')) }})">
                                @csrf
                                <button type="submit" class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-amber-600/10 hover:bg-amber-600 text-amber-400 hover:text-white text-xs font-medium rounded-lg transition-all">
                                    <i class="fa-solid fa-ban"></i> {{ __('Ban') }}
                                </button>
                            </form>
                            @endif

                            <form method="POST" action="{{ route('admin.users.destroy', $user) }}"
                                  onsubmit="return confirm({{ Js::from(__('Are you sure you want to delete this user?')) }})">
                                @csrf @method('DELETE')
                                <button type="submit"
                                        class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-red-600/10 hover:bg-red-600 text-red-400 hover:text-white text-xs font-medium rounded-lg transition-all">
                                    <i class="fa-solid fa-trash-can"></i>
                                </button>
                            </form>
                        @endif
                    </div>
                </td>
            </tr>
            @empty
            <tr>
                <td colspan="5" class="px-6 py-12 text-center text-slate-500">
                    <i class="fa-solid fa-users text-3xl mb-3 block text-slate-700"></i>
                    {{ __('No users found.') }}
                </td>
            </tr>
            @endforelse
        </tbody>
    </table>
</div>

@if($users->hasPages())
<div class="mt-6">
    {{ $users->links() }}
</div>
@endif

{{-- Stats --}}
<div class="mt-6 text-sm text-slate-500">
    Total: {{ $users->total() }} user{{ $users->total() !== 1 ? 's' : '' }}
</div>

@endsection
