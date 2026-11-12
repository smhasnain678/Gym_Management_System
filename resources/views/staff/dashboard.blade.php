@extends('layouts.app')

@section('title', __('Staff Dashboard'))
@section('page_title', __('Staff Dashboard'))

@section('content')
<div class="space-y-6">

    {{-- Welcome header --}}
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-gray-900">{{ __('Front Desk Dashboard') }}</h1>
            <p class="text-sm text-gray-500 mt-1">{{ __('Welcome back, :name. Manage check-ins, memberships, and fee collection.', ['name' => auth()->user()->name]) }}</p>
        </div>
        <div class="flex items-center gap-2 flex-wrap">
            <a href="{{ route('members.create') }}"
               class="inline-flex items-center gap-1.5 px-4 py-2 text-sm font-semibold text-white rounded-xl shadow-sm transition-all active:scale-95 hover:opacity-90"
               style="background-color: #22C55E;">
                <i data-lucide="user-plus" class="w-4 h-4"></i>
                {{ __('Add Member') }}
            </a>
            <a href="{{ route('attendances.index') }}"
               class="inline-flex items-center gap-1.5 px-4 py-2 text-sm font-semibold text-gray-700 bg-white border border-gray-200 rounded-xl hover:bg-gray-50 transition-colors">
                <i data-lucide="calendar-check" class="w-4 h-4 text-emerald-600"></i>
                {{ __('Mark Attendance') }}
            </a>
            <a href="{{ route('fees.index') }}"
               class="inline-flex items-center gap-1.5 px-4 py-2 text-sm font-semibold text-gray-700 bg-white border border-gray-200 rounded-xl hover:bg-gray-50 transition-colors">
                <i data-lucide="credit-card" class="w-4 h-4 text-emerald-600"></i>
                {{ __('Collect Fee') }}
            </a>
        </div>
    </div>

    {{-- Operational Desk Metrics (NO revenue/expenses) --}}
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-5">
        {{-- Today's Check-ins --}}
        <div class="bg-white rounded-2xl p-6 shadow-sm border border-gray-100 flex items-center justify-between">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">{{ __("Today's Check-ins") }}</p>
                <h3 class="text-3xl font-bold text-gray-900 mt-1">{{ number_format($todaysCheckins) }}</h3>
                <p class="text-xs text-emerald-600 mt-1">{{ __('Members present today') }}</p>
            </div>
            <div class="w-12 h-12 rounded-xl flex items-center justify-center text-white" style="background: linear-gradient(135deg, #22C55E, #16A34A);">
                <i data-lucide="calendar-check" class="w-6 h-6"></i>
            </div>
        </div>

        {{-- Active Members --}}
        <div class="bg-white rounded-2xl p-6 shadow-sm border border-gray-100 flex items-center justify-between">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">{{ __('Active Members') }}</p>
                <h3 class="text-3xl font-bold text-gray-900 mt-1">{{ number_format($activeMembers) }}</h3>
                <p class="text-xs text-blue-600 mt-1">{{ __('Registered gym members') }}</p>
            </div>
            <div class="w-12 h-12 rounded-xl flex items-center justify-center text-white bg-blue-500">
                <i data-lucide="users" class="w-6 h-6"></i>
            </div>
        </div>

        {{-- Pending Fees count --}}
        <div class="bg-white rounded-2xl p-6 shadow-sm border border-gray-100 flex items-center justify-between">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">{{ __('Pending Fees') }}</p>
                <h3 class="text-3xl font-bold text-gray-900 mt-1">{{ number_format($pendingFeesCount) }}</h3>
                <p class="text-xs text-amber-600 mt-1">{{ __('Members with dues') }}</p>
            </div>
            <div class="w-12 h-12 rounded-xl flex items-center justify-center text-white bg-amber-500">
                <i data-lucide="clock" class="w-6 h-6"></i>
            </div>
        </div>
    </div>

    {{-- Today's Check-in Feed & Quick Intake --}}
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        {{-- Recent Check-ins today --}}
        <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between" style="background-color: #F8FAFC;">
                <h3 class="text-base font-semibold text-gray-900 flex items-center gap-2">
                    <i data-lucide="activity" class="w-5 h-5 text-emerald-500"></i>
                    {{ __("Today's Recent Check-ins") }}
                </h3>
                <a href="{{ route('attendances.index') }}" class="text-xs font-semibold text-emerald-600 hover:text-emerald-700">
                    {{ __('Manage All') }} →
                </a>
            </div>
            <div class="p-6">
                @if($recentCheckins->isEmpty())
                    <p class="text-center py-6 text-sm text-gray-500">{{ __('No check-ins recorded yet today.') }}</p>
                @else
                    <div class="space-y-3">
                        @foreach($recentCheckins as $att)
                        <div class="flex items-center justify-between p-3 rounded-xl bg-gray-50 hover:bg-gray-100/70 transition-colors">
                            <div class="flex items-center gap-3">
                                <div class="w-8 h-8 rounded-full bg-emerald-100 text-emerald-700 font-bold text-xs flex items-center justify-center">
                                    {{ strtoupper(substr($att->member->name ?? 'M', 0, 1)) }}
                                </div>
                                <div>
                                    <p class="text-sm font-semibold text-gray-900">{{ $att->member->name ?? __('Unknown') }}</p>
                                    <p class="text-xs text-gray-500">{{ $att->member->code ?? '' }}</p>
                                </div>
                            </div>
                            <div class="text-right">
                                <span class="text-xs font-mono font-medium text-emerald-700 bg-emerald-50 px-2 py-1 rounded">
                                    {{ $att->check_in_time ?? __('Present') }}
                                </span>
                            </div>
                        </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>

        {{-- Front Desk Quick Actions Panel --}}
        <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6 space-y-4">
            <h3 class="text-base font-semibold text-gray-900 flex items-center gap-2">
                <i data-lucide="zap" class="w-5 h-5 text-amber-500"></i>
                {{ __('Front Desk Shortcuts') }}
            </h3>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <a href="{{ route('members.create') }}" class="p-4 rounded-xl border border-gray-200 hover:border-emerald-500 hover:bg-emerald-50/30 transition-all flex items-start gap-3">
                    <i data-lucide="user-plus" class="w-5 h-5 text-emerald-600 mt-0.5"></i>
                    <div>
                        <p class="text-sm font-semibold text-gray-900">{{ __('Register Member') }}</p>
                        <p class="text-xs text-gray-500 mt-0.5">{{ __('New athlete onboarding') }}</p>
                    </div>
                </a>
                <a href="{{ route('attendances.index') }}" class="p-4 rounded-xl border border-gray-200 hover:border-blue-500 hover:bg-blue-50/30 transition-all flex items-start gap-3">
                    <i data-lucide="check-square" class="w-5 h-5 text-blue-600 mt-0.5"></i>
                    <div>
                        <p class="text-sm font-semibold text-gray-900">{{ __('Mark Attendance') }}</p>
                        <p class="text-xs text-gray-500 mt-0.5">{{ __('Daily check-in sheet') }}</p>
                    </div>
                </a>
                <a href="{{ route('fees.index') }}" class="p-4 rounded-xl border border-gray-200 hover:border-amber-500 hover:bg-amber-50/30 transition-all flex items-start gap-3">
                    <i data-lucide="credit-card" class="w-5 h-5 text-amber-600 mt-0.5"></i>
                    <div>
                        <p class="text-sm font-semibold text-gray-900">{{ __('Collect Fee') }}</p>
                        <p class="text-xs text-gray-500 mt-0.5">{{ __('Record member payment') }}</p>
                    </div>
                </a>
                <a href="{{ route('members.index') }}" class="p-4 rounded-xl border border-gray-200 hover:border-purple-500 hover:bg-purple-50/30 transition-all flex items-start gap-3">
                    <i data-lucide="search" class="w-5 h-5 text-purple-600 mt-0.5"></i>
                    <div>
                        <p class="text-sm font-semibold text-gray-900">{{ __('Member Directory') }}</p>
                        <p class="text-xs text-gray-500 mt-0.5">{{ __('Search and view members') }}</p>
                    </div>
                </a>
            </div>
        </div>
    </div>

</div>
@endsection
