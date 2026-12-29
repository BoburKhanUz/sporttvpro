@extends('layouts.admin')
@section('title', __('Edit Channel') . ': ' . $channel->name)

@section('content')
<form action="{{ route('admin.channels.update', $channel) }}" method="POST" enctype="multipart/form-data"
      x-data="channelEditForm()" class="space-y-6">
    @csrf @method('PUT')

    {{-- ═══════════ Channel Info ═══════════ --}}
    <div class="bg-slate-900 border border-slate-800 rounded-2xl p-6">
        <h3 class="text-lg font-semibold mb-5 flex items-center gap-2">
            <i class="fa-solid fa-tv text-red-400"></i> {{ __('Channel Information') }}
        </h3>
        <div class="grid lg:grid-cols-2 gap-5">
            <div>
                <label class="block text-sm font-medium text-slate-300 mb-1.5">{{ __('Channel Name') }} *</label>
                <input type="text" name="name" value="{{ old('name', $channel->name) }}" required
                       class="w-full px-4 py-2.5 bg-slate-800 border border-slate-700 rounded-xl text-sm focus:ring-2 focus:ring-red-500 focus:border-transparent">
                @error('name') <p class="text-red-400 text-xs mt-1">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-300 mb-1.5">{{ __('Slug') }}</label>
                <input type="text" name="slug" value="{{ old('slug', $channel->slug) }}"
                       class="w-full px-4 py-2.5 bg-slate-800 border border-slate-700 rounded-xl text-sm font-mono focus:ring-2 focus:ring-red-500 focus:border-transparent">
                @error('slug') <p class="text-red-400 text-xs mt-1">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-300 mb-1.5">{{ __('Sports Category') }}</label>
                <select name="sports_category_id" class="w-full px-4 py-2.5 bg-slate-800 border border-slate-700 rounded-xl text-sm focus:ring-2 focus:ring-red-500">
                    <option value="">— {{ __('Select Sport') }} —</option>
                    @foreach($sports as $sport)
                    <option value="{{ $sport->id }}" {{ old('sports_category_id', $channel->sports_category_id) == $sport->id ? 'selected' : '' }}>{{ $sport->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-300 mb-1.5">
                    <i class="fa-solid fa-flag text-slate-500 mr-1"></i> {{ __('Country') }}
                </label>
                <div class="grid grid-cols-2 gap-3">
                    <input type="text" name="country_code" value="{{ old('country_code', $channel->country_code) }}" placeholder="US, GB, UZ..."
                           class="px-4 py-2.5 bg-slate-800 border border-slate-700 rounded-xl text-sm uppercase focus:ring-2 focus:ring-red-500" maxlength="5">
                    <input type="text" name="country_name" value="{{ old('country_name', $channel->country_name) }}" placeholder="{{ __('Country name') }}"
                           class="px-4 py-2.5 bg-slate-800 border border-slate-700 rounded-xl text-sm focus:ring-2 focus:ring-red-500">
                </div>
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-300 mb-1.5">
                    <i class="fa-solid fa-language text-slate-500 mr-1"></i> {{ __('Broadcast Language') }}
                </label>
                <input type="text" name="broadcast_language" value="{{ old('broadcast_language', $channel->broadcast_language) }}" placeholder="English, Russian, Uzbek..."
                       class="w-full px-4 py-2.5 bg-slate-800 border border-slate-700 rounded-xl text-sm focus:ring-2 focus:ring-red-500">
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-300 mb-1.5">{{ __('Logo') }}</label>
                @if($channel->logo_path)
                <div class="flex items-center gap-3 mb-2">
                    <img src="{{ $channel->logo_url }}" class="w-12 h-12 rounded-lg object-cover border border-slate-700" loading="lazy">
                    <span class="text-xs text-slate-500">{{ __('Current logo') }}</span>
                </div>
                @endif
                <input type="file" name="logo" accept="image/*" class="w-full text-sm text-slate-400 file:mr-3 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-sm file:bg-slate-800 file:text-slate-300 hover:file:bg-slate-700">
            </div>
            <div class="lg:col-span-2">
                <label class="block text-sm font-medium text-slate-300 mb-1.5">{{ __('Description') }}</label>
                <textarea name="description" rows="3" class="w-full px-4 py-2.5 bg-slate-800 border border-slate-700 rounded-xl text-sm focus:ring-2 focus:ring-red-500">{{ old('description', $channel->description) }}</textarea>
            </div>
        </div>
        <div class="grid sm:grid-cols-3 gap-4 mt-5 pt-5 border-t border-slate-800">
            <div>
                <label class="block text-sm font-medium text-slate-300 mb-1.5">{{ __('Priority') }}</label>
                <input type="number" name="priority" value="{{ old('priority', $channel->priority) }}" min="0" class="w-full px-4 py-2.5 bg-slate-800 border border-slate-700 rounded-xl text-sm focus:ring-2 focus:ring-red-500">
            </div>
            <label class="flex items-center gap-2 cursor-pointer pt-7">
                <input type="hidden" name="is_active" value="0">
                <input type="checkbox" name="is_active" value="1" {{ old('is_active', $channel->is_active) ? 'checked' : '' }} class="w-4 h-4 rounded bg-slate-800 border-slate-600 text-red-500 focus:ring-red-500">
                <span class="text-sm text-slate-300">{{ __('Active') }}</span>
            </label>
            <label class="flex items-center gap-2 cursor-pointer pt-7">
                <input type="hidden" name="is_featured" value="0">
                <input type="checkbox" name="is_featured" value="1" {{ old('is_featured', $channel->is_featured) ? 'checked' : '' }} class="w-4 h-4 rounded bg-slate-800 border-slate-600 text-red-500 focus:ring-red-500">
                <span class="text-sm text-slate-300">{{ __('Featured') }}</span>
            </label>
        </div>
    </div>

    {{-- ═══════════ Streams ═══════════ --}}
    <div class="bg-slate-900 border border-slate-800 rounded-2xl p-6">
        <div class="flex items-center justify-between mb-5">
            <h3 class="text-lg font-semibold flex items-center gap-2">
                <i class="fa-solid fa-tower-broadcast text-red-400"></i> {{ __('Streams') }}
                <span class="text-xs font-normal text-slate-500 ml-1" x-text="'(' + streams.length + ')'"></span>
            </h3>
            <button type="button" @click="addStream()"
                    class="inline-flex items-center gap-2 px-3 py-1.5 bg-slate-800 hover:bg-slate-700 text-sm rounded-lg transition-colors">
                <i class="fa-solid fa-plus"></i> {{ __('Add Stream') }}
            </button>
        </div>

        <template x-if="streams.length === 0">
            <div class="text-center py-8 text-slate-500">
                <i class="fa-solid fa-tower-broadcast text-3xl mb-3"></i>
                <p class="text-sm">{{ __('No streams. Click "Add Stream" to add one.') }}</p>
            </div>
        </template>

        <div class="space-y-4">
            <template x-for="(stream, idx) in streams" :key="idx">
                <div class="border border-slate-700 rounded-xl p-4 relative">
                    <button type="button" @click="removeStream(idx)"
                            class="absolute top-3 right-3 w-7 h-7 rounded-lg bg-red-500/10 hover:bg-red-500/20 text-red-400 flex items-center justify-center transition-colors">
                        <i class="fa-solid fa-xmark text-xs"></i>
                    </button>
                    <input type="hidden" :name="'streams['+idx+'][id]'" :value="stream.id || ''">
                    <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-4 pr-10">
                        <div>
                            <label class="block text-xs font-medium text-slate-400 mb-1">{{ __('Label') }} *</label>
                            <input type="text" :name="'streams['+idx+'][label]'" x-model="stream.label" required
                                   placeholder="e.g. 1080p HD" class="w-full px-3 py-2 bg-slate-800 border border-slate-700 rounded-lg text-sm focus:ring-2 focus:ring-red-500">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-400 mb-1">{{ __('Quality') }}</label>
                            <select :name="'streams['+idx+'][quality]'" x-model="stream.quality"
                                    class="w-full px-3 py-2 bg-slate-800 border border-slate-700 rounded-lg text-sm focus:ring-2 focus:ring-red-500">
                                <option value="">—</option>
                                <option value="4K">4K</option>
                                <option value="1080p">1080p</option>
                                <option value="720p">720p</option>
                                <option value="480p">480p</option>
                                <option value="360p">360p</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-400 mb-1">{{ __('Priority') }}</label>
                            <input type="number" :name="'streams['+idx+'][priority]'" x-model="stream.priority" min="0"
                                   class="w-full px-3 py-2 bg-slate-800 border border-slate-700 rounded-lg text-sm focus:ring-2 focus:ring-red-500">
                        </div>
                        <div class="flex items-end pb-0.5 gap-4">
                            <label class="flex items-center gap-2 cursor-pointer">
                                <input type="hidden" :name="'streams['+idx+'][is_primary]'" value="0">
                                <input type="checkbox" :name="'streams['+idx+'][is_primary]'" value="1" x-model="stream.is_primary"
                                       class="w-4 h-4 rounded bg-slate-800 border-slate-600 text-red-500 focus:ring-red-500">
                                <span class="text-xs text-slate-300">{{ __('Primary') }}</span>
                            </label>
                            <label class="flex items-center gap-2 cursor-pointer">
                                <input type="hidden" :name="'streams['+idx+'][is_active]'" value="0">
                                <input type="checkbox" :name="'streams['+idx+'][is_active]'" value="1" x-model="stream.is_active"
                                       class="w-4 h-4 rounded bg-slate-800 border-slate-600 text-red-500 focus:ring-red-500">
                                <span class="text-xs text-slate-300">{{ __('Active') }}</span>
                            </label>
                            <label class="flex items-center gap-2 cursor-pointer">
                                <input type="hidden" :name="'streams['+idx+'][is_direct]'" value="0">
                                <input type="checkbox" :name="'streams['+idx+'][is_direct]'" value="1" x-model="stream.is_direct"
                                       class="w-4 h-4 rounded bg-slate-800 border-slate-600 text-red-500 focus:ring-red-500">
                                <span class="text-xs text-slate-300">{{ __('Play directly from the CDN') }}</span>
                            </label>
                        </div>
                        <div class="lg:col-span-4">
                            <label class="block text-xs font-medium text-slate-400 mb-1">{{ __('Stream URL') }} *</label>
                            <input type="text" :name="'streams['+idx+'][url]'" x-model="stream.url" required
                                   placeholder="https://... .m3u8" class="w-full px-3 py-2 bg-slate-800 border border-slate-700 rounded-lg text-sm font-mono focus:ring-2 focus:ring-red-500">
                        </div>
                    </div>
                </div>
            </template>
        </div>
    </div>

    {{-- ═══════════ Actions ═══════════ --}}
    <div class="flex items-center gap-3">
        <button type="submit" class="px-6 py-2.5 bg-red-600 hover:bg-red-700 text-white text-sm font-medium rounded-xl transition-colors">
            <i class="fa-solid fa-check mr-1"></i> {{ __('Update Channel') }}
        </button>
        <a href="{{ route('admin.channels.index') }}" class="px-6 py-2.5 bg-slate-800 hover:bg-slate-700 text-slate-300 text-sm font-medium rounded-xl transition-colors">{{ __('Cancel') }}</a>
    </div>
</form>

@push('scripts')
<script>
function channelEditForm() {
    return {
        streams: @json($streamsJson),
        addStream() {
            this.streams.push({ id: null, label: '', url: '', quality: '720p', is_primary: false, is_active: true, is_direct: false, priority: this.streams.length });
        },
        removeStream(idx) {
            this.streams.splice(idx, 1);
        }
    }
}
</script>
@endpush

@endsection
