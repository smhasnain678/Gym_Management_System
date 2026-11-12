@extends('layouts.app')

@section('title', __('Trainer Dashboard'))
@section('page_title', __('Trainer Dashboard'))

@section('content')
<div class="space-y-6">

    {{-- Welcome header --}}
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold tracking-tight" style="color: #111827;">{{ __('Trainer Dashboard') }}</h1>
            <p class="text-sm mt-1" style="color: #6B7280;">{{ __('Welcome back, :name. Here is an overview of your assigned members.', ['name' => auth()->user()->name]) }}</p>
        </div>
        <div class="flex items-center gap-2">
            <a href="{{ route('attendances.index') }}"
               class="inline-flex items-center gap-2 px-4 py-2 text-sm font-semibold text-white rounded-xl shadow-sm transition-all active:scale-95 hover:opacity-90"
               style="background-color: #22C55E;">
                <i data-lucide="calendar-check" class="w-4 h-4"></i>
                {{ __('Mark Attendance') }}
            </a>
            <a href="{{ route('members.index') }}"
               class="inline-flex items-center gap-2 px-4 py-2 text-sm font-semibold rounded-xl border border-gray-200 bg-white hover:bg-gray-50 transition-colors"
               style="color: #374151;">
                <i data-lucide="users" class="w-4 h-4"></i>
                {{ __('Assigned Members') }}
            </a>
        </div>
    </div>

    {{-- Metrics Cards (Assigned only) --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
        {{-- Total Assigned Members --}}
        <div class="bg-white rounded-2xl p-5 shadow-sm border border-gray-100 flex items-center justify-between">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">{{ __('Assigned Members') }}</p>
                <h3 class="text-2xl font-bold text-gray-900 mt-1">{{ number_format($assignedMembersCount) }}</h3>
                <p class="text-xs text-gray-500 mt-1">{{ __(':active active', ['active' => $assignedActiveCount]) }}</p>
            </div>
            <div class="w-12 h-12 rounded-xl flex items-center justify-center text-white" style="background: linear-gradient(135deg, #22C55E, #16A34A);">
                <i data-lucide="users" class="w-6 h-6"></i>
            </div>
        </div>

        {{-- Today's Check-ins (Assigned) --}}
        <div class="bg-white rounded-2xl p-5 shadow-sm border border-gray-100 flex items-center justify-between">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">{{ __("Today's Assigned Check-ins") }}</p>
                <h3 class="text-2xl font-bold text-gray-900 mt-1">{{ number_format($todaysCheckins) }}</h3>
                <p class="text-xs text-emerald-600 mt-1">{{ __('Checked in today') }}</p>
            </div>
            <div class="w-12 h-12 rounded-xl flex items-center justify-center text-white bg-blue-500">
                <i data-lucide="check-circle" class="w-6 h-6"></i>
            </div>
        </div>

        {{-- Expiring Memberships (Next 7 days) --}}
        <div class="bg-white rounded-2xl p-5 shadow-sm border border-gray-100 flex items-center justify-between">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">{{ __('Expiring Soon') }}</p>
                <h3 class="text-2xl font-bold text-gray-900 mt-1">{{ number_format($expiringSoonCount) }}</h3>
                <p class="text-xs text-amber-600 mt-1">{{ __('Within next 7 days') }}</p>
            </div>
            <div class="w-12 h-12 rounded-xl flex items-center justify-center text-white bg-amber-500">
                <i data-lucide="alert-triangle" class="w-6 h-6"></i>
            </div>
        </div>

        {{-- Quick Actions Card --}}
        <div class="bg-white rounded-2xl p-5 shadow-sm border border-gray-100 flex flex-col justify-between">
            <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">{{ __('Quick Shortcuts') }}</p>
            <div class="flex items-center gap-2 mt-2">
                <a href="{{ route('members.index') }}" class="text-xs font-medium px-3 py-1.5 rounded-lg bg-gray-100 hover:bg-gray-200 text-gray-800 transition-colors">
                    {{ __('Member List') }}
                </a>
                <a href="{{ route('attendances.index') }}" class="text-xs font-medium px-3 py-1.5 rounded-lg bg-green-50 hover:bg-green-100 text-green-700 transition-colors">
                    {{ __('Attendance') }}
                </a>
            </div>
        </div>
    </div>

    {{-- Assigned Members List --}}
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between" style="background-color: #F8FAFC;">
            <h3 class="text-base font-semibold text-gray-900 flex items-center gap-2">
                <i data-lucide="user-check" class="w-5 h-5 text-emerald-500"></i>
                {{ __('Recent Assigned Members') }}
            </h3>
            <a href="{{ route('members.index') }}" class="text-xs font-semibold text-emerald-600 hover:text-emerald-700">
                {{ __('View All (:count)', ['count' => $assignedMembersCount]) }} →
            </a>
        </div>
        <div class="p-6">
            @if($assignedMembers->isEmpty())
                <div class="text-center py-8 text-gray-500 text-sm">
                    {{ __('No members are currently assigned to you.') }}
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-sm text-left">
                        <thead class="text-xs uppercase bg-gray-50 text-gray-500 border-b border-gray-100">
                            <tr>
                                <th class="py-3 px-4">{{ __('Member') }}</th>
                                <th class="py-3 px-4">{{ __('Code') }}</th>
                                <th class="py-3 px-4">{{ __('Status') }}</th>
                                <th class="py-3 px-4">{{ __('Phone') }}</th>
                                <th class="py-3 px-4 text-right">{{ __('Action') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach($assignedMembers as $m)
                            <tr class="hover:bg-gray-50/50 transition-colors">
                                <td class="py-3 px-4 font-medium text-gray-900">{{ $m->name }}</td>
                                <td class="py-3 px-4 font-mono text-xs text-gray-600">{{ $m->code }}</td>
                                <td class="py-3 px-4">
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold {{ $m->status === 'active' ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-700' }}">
                                        {{ ucfirst($m->status) }}
                                    </span>
                                </td>
                                <td class="py-3 px-4 text-gray-600">{{ $m->phone }}</td>
                                <td class="py-3 px-4 text-right">
                                    <a href="{{ route('members.show', $m) }}" class="text-xs font-semibold text-emerald-600 hover:text-emerald-700">
                                        {{ __('View Details') }}
                                    </a>
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>

</div>
@endsection
