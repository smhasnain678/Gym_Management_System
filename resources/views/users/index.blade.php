@extends('layouts.app')

@section('title', __('User & Staff Management'))
@section('meta_description', __('Manage gym staff accounts, roles, and action-level permissions.'))
@section('page_title', __('User & Staff Management'))

@section('content')
<div class="max-w-7xl mx-auto space-y-6">

    {{-- Header & Stats --}}
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div class="flex items-center gap-4 flex-wrap">
            <div class="px-4 py-3 bg-white rounded-2xl shadow-sm border border-gray-100 flex items-center gap-3">
                <div class="p-2 rounded-xl" style="background-color: #E0E7FF; color: #4338CA;">
                    <i data-lucide="user-cog" class="w-5 h-5"></i>
                </div>
                <div>
                    <p class="text-xs font-medium text-gray-500">{{ __('Total Accounts') }}</p>
                    <p class="text-lg font-bold text-gray-900">{{ $stats['total'] }}</p>
                </div>
            </div>
            <div class="px-4 py-3 bg-white rounded-2xl shadow-sm border border-gray-100 flex items-center gap-3">
                <div class="p-2 rounded-xl" style="background-color: #E0F2FE; color: #0284C7;">
                    <i data-lucide="dumbbell" class="w-5 h-5"></i>
                </div>
                <div>
                    <p class="text-xs font-medium text-gray-500">{{ __('Trainers') }}</p>
                    <p class="text-lg font-bold text-gray-900">{{ $stats['trainers'] }}</p>
                </div>
            </div>
            <div class="px-4 py-3 bg-white rounded-2xl shadow-sm border border-gray-100 flex items-center gap-3">
                <div class="p-2 rounded-xl" style="background-color: #ECFDF5; color: #047857;">
                    <i data-lucide="shield-check" class="w-5 h-5"></i>
                </div>
                <div>
                    <p class="text-xs font-medium text-gray-500">{{ __('Receptionists') }}</p>
                    <p class="text-lg font-bold text-gray-900">{{ $stats['receptionist'] }}</p>
                </div>
            </div>
            <div class="px-4 py-3 bg-white rounded-2xl shadow-sm border border-gray-100 flex items-center gap-3">
                <div class="p-2 rounded-xl" style="background-color: #DCFCE7; color: #15803D;">
                    <i data-lucide="check-circle" class="w-5 h-5"></i>
                </div>
                <div>
                    <p class="text-xs font-medium text-gray-500">{{ __('Active') }}</p>
                    <p class="text-lg font-bold text-gray-900">{{ $stats['active'] }}</p>
                </div>
            </div>
        </div>

        <a href="{{ route('users.create') }}"
           class="inline-flex items-center justify-center gap-2 px-5 py-2.5 text-sm font-semibold text-white rounded-xl shadow-sm hover:shadow-md transition-all active:scale-95"
           style="background-color: #22C55E;">
            <i data-lucide="user-plus" class="w-4 h-4"></i> {{ __('Add Staff User') }}
        </a>
    </div>

    {{-- Filters --}}
    <div class="bg-white p-4 rounded-2xl shadow-sm border border-gray-100">
        <form method="GET" action="{{ route('users.index') }}" class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 gap-4">
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">{{ __('Search') }}</label>
                <div class="relative">
                    <input type="text"
                           name="search"
                           value="{{ request('search') }}"
                           placeholder="{{ __('Search name or email...') }}"
                           class="w-full pl-9 pr-4 py-2 border border-gray-200 rounded-xl text-sm focus:ring-2 focus:ring-green-500 focus:border-green-500">
                    <i data-lucide="search" class="w-4 h-4 text-gray-400 absolute left-3 top-2.5"></i>
                </div>
            </div>

            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">{{ __('Role') }}</label>
                <select name="role"
                        class="w-full px-3 py-2 border border-gray-200 rounded-xl text-sm focus:ring-2 focus:ring-green-500 focus:border-green-500">
                    <option value="">{{ __('All Roles') }}</option>
                    <option value="admin" {{ request('role') === 'admin' ? 'selected' : '' }}>{{ __('Owner (Admin)') }}</option>
                    <option value="trainer" {{ request('role') === 'trainer' ? 'selected' : '' }}>{{ __('Trainer') }}</option>
                    <option value="receptionist" {{ request('role') === 'receptionist' ? 'selected' : '' }}>{{ __('Receptionist') }}</option>
                </select>
            </div>

            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">{{ __('Status') }}</label>
                <select name="status"
                        class="w-full px-3 py-2 border border-gray-200 rounded-xl text-sm focus:ring-2 focus:ring-green-500 focus:border-green-500">
                    <option value="">{{ __('All Statuses') }}</option>
                    <option value="active" {{ request('status') === 'active' ? 'selected' : '' }}>{{ __('Active') }}</option>
                    <option value="inactive" {{ request('status') === 'inactive' ? 'selected' : '' }}>{{ __('Inactive') }}</option>
                </select>
            </div>

            <div class="flex items-end gap-2">
                <button type="submit"
                        class="flex-1 px-4 py-2 bg-gray-900 text-white text-sm font-medium rounded-xl hover:bg-gray-800 transition-colors">
                    {{ __('Filter') }}
                </button>
                <a href="{{ route('users.index') }}"
                   class="px-4 py-2 border border-gray-200 text-gray-600 text-sm font-medium rounded-xl hover:bg-gray-50 transition-colors">
                    {{ __('Reset') }}
                </a>
            </div>
        </form>
    </div>

    {{-- Users Table --}}
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm text-gray-600">
                <thead class="bg-gray-50 text-xs uppercase font-semibold text-gray-500 border-b border-gray-100">
                    <tr>
                        <th class="px-6 py-4">{{ __('User') }}</th>
                        <th class="px-6 py-4">{{ __('Role') }}</th>
                        <th class="px-6 py-4">{{ __('Linked Record') }}</th>
                        <th class="px-6 py-4">{{ __('Permissions') }}</th>
                        <th class="px-6 py-4">{{ __('Status') }}</th>
                        <th class="px-6 py-4 text-right">{{ __('Actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($users as $user)
                        <tr class="hover:bg-gray-50/50 transition-colors">
                            <td class="px-6 py-4">
                                <div class="flex items-center gap-3">
                                    <div class="w-10 h-10 rounded-full flex items-center justify-center font-bold text-white text-sm"
                                         style="background: linear-gradient(135deg, #10B981, #059669);">
                                        {{ strtoupper(substr($user->name, 0, 1)) }}
                                    </div>
                                    <div>
                                        <p class="font-semibold text-gray-900">{{ $user->name }}</p>
                                        <p class="text-xs text-gray-500">{{ $user->email }}</p>
                                    </div>
                                </div>
                            </td>

                            <td class="px-6 py-4">
                                @if($user->isAdmin())
                                    <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold bg-purple-100 text-purple-800">
                                        <i data-lucide="crown" class="w-3 h-3 mr-1"></i> {{ __('Owner (Admin)') }}
                                    </span>
                                @elseif($user->isTrainer())
                                    <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold bg-blue-100 text-blue-800">
                                        <i data-lucide="dumbbell" class="w-3 h-3 mr-1"></i> {{ __('Trainer') }}
                                    </span>
                                @elseif($user->isReceptionist())
                                    <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-800">
                                        <i data-lucide="shield-check" class="w-3 h-3 mr-1"></i> {{ __('Receptionist') }}
                                    </span>
                                @else
                                    <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold bg-gray-100 text-gray-800">
                                        {{ ucfirst($user->role) }}
                                    </span>
                                @endif
                            </td>

                            <td class="px-6 py-4 text-xs">
                                @if($user->isTrainer() && $user->trainer)
                                    <span class="text-blue-700 font-medium flex items-center gap-1">
                                        <i data-lucide="link" class="w-3.5 h-3.5"></i>
                                        {{ $user->trainer->name }} (#{{ $user->trainer->id }})
                                    </span>
                                @else
                                    <span class="text-gray-400">—</span>
                                @endif
                            </td>

                            <td class="px-6 py-4">
                                @if($user->isAdmin())
                                    <span class="text-xs text-purple-700 font-semibold">{{ __('Full System Access (Bypass)') }}</span>
                                @else
                                    <div class="flex flex-wrap gap-1 max-w-xs">
                                        @forelse($user->permissions as $perm)
                                            <span class="inline-block px-2 py-0.5 rounded text-[11px] font-medium bg-gray-100 text-gray-700">
                                                {{ $perm->permission }}
                                            </span>
                                        @empty
                                            <span class="text-xs text-gray-400 italic">{{ __('None granted') }}</span>
                                        @endforelse
                                    </div>
                                @endif
                            </td>

                            <td class="px-6 py-4">
                                @if($user->is_active)
                                    <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-medium bg-green-50 text-green-700 border border-green-200">
                                        <span class="w-1.5 h-1.5 rounded-full bg-green-500"></span> {{ __('Active') }}
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-medium bg-red-50 text-red-700 border border-red-200">
                                        <span class="w-1.5 h-1.5 rounded-full bg-red-500"></span> {{ __('Inactive') }}
                                    </span>
                                @endif
                            </td>

                            <td class="px-6 py-4 text-right">
                                <div class="inline-flex items-center gap-2">
                                    {{-- Edit Button --}}
                                    <a href="{{ route('users.edit', $user) }}"
                                       class="p-2 text-gray-500 hover:text-green-600 hover:bg-green-50 rounded-lg transition-colors"
                                       title="{{ __('Edit User') }}">
                                        <i data-lucide="edit-3" class="w-4 h-4"></i>
                                    </a>

                                    {{-- Deactivate Toggle (Self protected) --}}
                                    @if($user->id !== auth()->id())
                                        <form method="POST" action="{{ route('users.toggle-status', $user) }}" class="inline">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit"
                                                    onclick="return confirm('{{ $user->is_active ? __('Are you sure you want to deactivate this account?') : __('Are you sure you want to activate this account?') }}')"
                                                    class="p-2 rounded-lg transition-colors {{ $user->is_active ? 'text-gray-500 hover:text-red-600 hover:bg-red-50' : 'text-gray-500 hover:text-green-600 hover:bg-green-50' }}"
                                                    title="{{ $user->is_active ? __('Deactivate Account') : __('Activate Account') }}">
                                                <i data-lucide="{{ $user->is_active ? 'user-x' : 'user-check' }}" class="w-4 h-4"></i>
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-6 py-12 text-center text-gray-400">
                                <i data-lucide="users" class="w-12 h-12 mx-auto mb-3 opacity-30"></i>
                                <p class="text-base font-semibold text-gray-700">{{ __('No staff accounts found') }}</p>
                                <p class="text-xs text-gray-500 mt-1">{{ __('Try adjusting your search or filters.') }}</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($users->hasPages())
            <div class="p-4 border-t border-gray-100">
                {{ $users->links() }}
            </div>
        @endif
    </div>

</div>
@endsection
