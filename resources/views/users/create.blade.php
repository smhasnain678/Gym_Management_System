@extends('layouts.app')

@section('title', __('Add Staff User'))
@section('meta_description', __('Create a new staff login account with action-level permissions.'))
@section('page_title', __('Add Staff User'))

@section('content')
<div class="max-w-4xl mx-auto space-y-6">

    {{-- Breadcrumb & Back --}}
    <div class="flex items-center justify-between">
        <a href="{{ route('users.index') }}"
           class="inline-flex items-center gap-2 text-sm text-gray-500 hover:text-gray-900 transition-colors">
            <i data-lucide="arrow-left" class="w-4 h-4"></i>
            {{ __('Back to Users') }}
        </a>
    </div>

    {{-- Card Form --}}
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6 sm:p-8">
        <div class="border-b border-gray-100 pb-4 mb-6">
            <h2 class="text-xl font-bold text-gray-900">{{ __('Provision Staff Account') }}</h2>
            <p class="text-xs text-gray-500 mt-1">
                {{ __('Create a Trainer or Receptionist account. Members are provisioned exclusively through the Members module.') }}
            </p>
        </div>

        <form action="{{ route('users.store') }}" method="POST" id="user-form" class="space-y-6">
            @csrf

            {{-- Basic Info Grid --}}
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">

                {{-- Name --}}
                <div>
                    <label for="name" class="block text-sm font-semibold text-gray-700 mb-1">
                        {{ __('Full Name') }} <span class="text-red-500">*</span>
                    </label>
                    <input type="text"
                           name="name"
                           id="name"
                           value="{{ old('name') }}"
                           required
                           class="w-full px-4 py-2.5 rounded-xl border border-gray-200 focus:ring-2 focus:ring-green-500 focus:border-green-500 text-sm @error('name') border-red-500 @enderror"
                           placeholder="{{ __('e.g., Alex Johnson') }}">
                    @error('name')
                        <p class="text-xs text-red-500 mt-1">{{ $message }}</p>
                    @enderror
                </div>

                {{-- Email --}}
                <div>
                    <label for="email" class="block text-sm font-semibold text-gray-700 mb-1">
                        {{ __('Email Address') }} <span class="text-red-500">*</span>
                    </label>
                    <input type="email"
                           name="email"
                           id="email"
                           value="{{ old('email') }}"
                           required
                           class="w-full px-4 py-2.5 rounded-xl border border-gray-200 focus:ring-2 focus:ring-green-500 focus:border-green-500 text-sm @error('email') border-red-500 @enderror"
                           placeholder="{{ __('alex@warmup.test') }}">
                    @error('email')
                        <p class="text-xs text-red-500 mt-1">{{ $message }}</p>
                    @enderror
                </div>

                {{-- Role Selection --}}
                <div>
                    <label for="role" class="block text-sm font-semibold text-gray-700 mb-1">
                        {{ __('Staff Role') }} <span class="text-red-500">*</span>
                    </label>
                    <select name="role"
                            id="role"
                            required
                            class="w-full px-4 py-2.5 rounded-xl border border-gray-200 focus:ring-2 focus:ring-green-500 focus:border-green-500 text-sm @error('role') border-red-500 @enderror">
                        <option value="">{{ __('-- Select Role --') }}</option>
                        <option value="trainer" {{ old('role') === 'trainer' ? 'selected' : '' }}>{{ __('Trainer') }}</option>
                        <option value="receptionist" {{ old('role') === 'receptionist' ? 'selected' : '' }}>{{ __('Receptionist') }}</option>
                    </select>
                    @error('role')
                        <p class="text-xs text-red-500 mt-1">{{ $message }}</p>
                    @enderror
                </div>

                {{-- Trainer Linkage (Shown only when Role == Trainer) --}}
                <div id="trainer-link-group" class="{{ old('role') === 'trainer' ? '' : 'hidden' }}">
                    <label for="trainer_id" class="block text-sm font-semibold text-gray-700 mb-1">
                        {{ __('Link to Trainer Record') }} <span class="text-red-500">*</span>
                    </label>
                    <select name="trainer_id"
                            id="trainer_id"
                            class="w-full px-4 py-2.5 rounded-xl border border-gray-200 focus:ring-2 focus:ring-green-500 focus:border-green-500 text-sm @error('trainer_id') border-red-500 @enderror">
                        <option value="">{{ __('-- Select Unlinked Trainer --') }}</option>
                        @foreach($unlinkedTrainers as $trainer)
                            <option value="{{ $trainer->id }}" {{ old('trainer_id') == $trainer->id ? 'selected' : '' }}>
                                {{ $trainer->name }} ({{ $trainer->phone }})
                            </option>
                        @endforeach
                    </select>
                    <p class="text-[11px] text-gray-500 mt-1">
                        {{ __('Trainer accounts mandatorily require an unlinked Trainer business profile.') }}
                    </p>
                    @error('trainer_id')
                        <p class="text-xs text-red-500 mt-1">{{ $message }}</p>
                    @enderror
                </div>

                {{-- Password with Generator --}}
                <div>
                    <div class="flex items-center justify-between mb-1">
                        <label for="password" class="block text-sm font-semibold text-gray-700">
                            {{ __('Password') }} <span class="text-red-500">*</span>
                        </label>
                        <button type="button"
                                id="btn-generate-password"
                                class="text-xs text-green-600 hover:text-green-700 font-semibold flex items-center gap-1">
                            <i data-lucide="key" class="w-3.5 h-3.5"></i> {{ __('Generate') }}
                        </button>
                    </div>
                    <input type="password"
                           name="password"
                           id="password"
                           required
                           class="w-full px-4 py-2.5 rounded-xl border border-gray-200 focus:ring-2 focus:ring-green-500 focus:border-green-500 text-sm @error('password') border-red-500 @enderror"
                           placeholder="{{ __('Minimum 8 characters') }}">
                    @error('password')
                        <p class="text-xs text-red-500 mt-1">{{ $message }}</p>
                    @enderror
                </div>

                {{-- Password Confirmation --}}
                <div>
                    <label for="password_confirmation" class="block text-sm font-semibold text-gray-700 mb-1">
                        {{ __('Confirm Password') }} <span class="text-red-500">*</span>
                    </label>
                    <input type="password"
                           name="password_confirmation"
                           id="password_confirmation"
                           required
                           class="w-full px-4 py-2.5 rounded-xl border border-gray-200 focus:ring-2 focus:ring-green-500 focus:border-green-500 text-sm"
                           placeholder="{{ __('Repeat password') }}">
                </div>
            </div>

            {{-- Permission Matrix Section --}}
            <div class="pt-6 border-t border-gray-100">
                <div class="flex items-center justify-between mb-4">
                    <div>
                        <h3 class="text-base font-bold text-gray-900">{{ __('Action-Level Permissions') }}</h3>
                        <p class="text-xs text-gray-500">
                            {{ __("Configure individual permissions restricted to the selected role's immutable ceiling.") }}
                        </p>
                    </div>
                </div>

                @error('permissions')
                    <div class="p-3 mb-4 rounded-xl bg-red-50 border border-red-200 text-xs text-red-700">
                        {{ $message }}
                    </div>
                @enderror

                <div class="space-y-4" id="permissions-container">
                    @foreach($groupedPermissions as $module => $items)
                        <div class="border border-gray-200 rounded-xl overflow-hidden permission-module-card" data-module="{{ $module }}">
                            <div class="bg-gray-50/80 px-4 py-3 flex items-center justify-between">
                                <span class="font-semibold text-sm text-gray-800 uppercase tracking-wide">
                                    {{ ucfirst($module) }}
                                </span>
                                <button type="button"
                                        class="text-xs text-green-600 hover:text-green-700 font-semibold btn-check-all"
                                        data-module="{{ $module }}">
                                    {{ __('Check All') }}
                                </button>
                            </div>

                            <div class="p-4 grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-3">
                                @foreach($items as $item)
                                    <label class="flex items-center gap-2.5 text-xs text-gray-700 p-2 rounded-lg hover:bg-gray-50 cursor-pointer border border-transparent hover:border-gray-100 permission-item"
                                           data-permission="{{ $item['permission'] }}">
                                        <input type="checkbox"
                                               name="permissions[]"
                                               value="{{ $item['permission'] }}"
                                               {{ in_array($item['permission'], old('permissions', [])) ? 'checked' : '' }}
                                               class="w-4 h-4 text-green-600 rounded border-gray-300 focus:ring-green-500 permission-checkbox">
                                        <span class="font-medium">{{ $item['label'] }}</span>
                                        <span class="text-[10px] text-gray-400 font-mono">({{ $item['permission'] }})</span>
                                    </label>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>

            {{-- Submit Buttons --}}
            <div class="pt-6 border-t border-gray-100 flex items-center justify-end gap-3">
                <a href="{{ route('users.index') }}"
                   class="px-5 py-2.5 rounded-xl border border-gray-200 text-sm font-medium text-gray-600 hover:bg-gray-50 transition-colors">
                    {{ __('Cancel') }}
                </a>
                <button type="submit"
                        class="px-6 py-2.5 rounded-xl text-sm font-semibold text-white shadow-sm hover:shadow transition-all active:scale-95"
                        style="background-color: #22C55E;">
                    {{ __('Create Account') }}
                </button>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const roleSelect = document.getElementById('role');
    const trainerGroup = document.getElementById('trainer-link-group');
    const trainerSelect = document.getElementById('trainer_id');
    const btnGenerate = document.getElementById('btn-generate-password');
    const passwordInput = document.getElementById('password');
    const confirmInput = document.getElementById('password_confirmation');

    const ceilings = @json($ceilings);

    function updateRoleUI() {
        const role = roleSelect.value;

        // Toggle trainer link
        if (role === 'trainer') {
            trainerGroup.classList.remove('hidden');
            trainerSelect.setAttribute('required', 'required');
        } else {
            trainerGroup.classList.add('hidden');
            trainerSelect.removeAttribute('required');
        }

        // Filter permissions by role ceiling
        const allowedCeiling = ceilings[role] || [];
        document.querySelectorAll('.permission-item').forEach(item => {
            const perm = item.getAttribute('data-permission');
            const checkbox = item.querySelector('.permission-checkbox');

            if (role && !allowedCeiling.includes(perm)) {
                item.classList.add('opacity-30', 'pointer-events-none');
                checkbox.checked = false;
                checkbox.disabled = true;
            } else {
                item.classList.remove('opacity-30', 'pointer-events-none');
                checkbox.disabled = false;
            }
        });

        // Hide module card if all items are disabled
        document.querySelectorAll('.permission-module-card').forEach(card => {
            const activeItems = card.querySelectorAll('.permission-item:not(.opacity-30)');
            if (role && activeItems.length === 0) {
                card.classList.add('hidden');
            } else {
                card.classList.remove('hidden');
            }
        });
    }

    roleSelect.addEventListener('change', updateRoleUI);
    updateRoleUI();

    // Check all functionality per module
    document.querySelectorAll('.btn-check-all').forEach(btn => {
        btn.addEventListener('click', function () {
            const moduleName = this.getAttribute('data-module');
            const card = document.querySelector(`.permission-module-card[data-module="${moduleName}"]`);
            const checkboxes = card.querySelectorAll('.permission-checkbox:not(:disabled)');
            const allChecked = Array.from(checkboxes).every(cb => cb.checked);

            checkboxes.forEach(cb => cb.checked = !allChecked);
        });
    });

    // Password Generator
    btnGenerate.addEventListener('click', function () {
        const chars = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789!@#$%&*';
        let pass = '';
        for (let i = 0; i < 12; i++) {
            pass += chars.charAt(Math.floor(Math.random() * chars.length));
        }
        passwordInput.type = 'text';
        confirmInput.type = 'text';
        passwordInput.value = pass;
        confirmInput.value = pass;
    });
});
</script>
@endsection
