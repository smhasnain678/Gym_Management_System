@extends('layouts.app')

@section('title', __('Member Dashboard'))
@section('page_title', __('Member Dashboard'))

@section('content')
<div class="space-y-6">

    {{-- Welcome header --}}
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-gray-900">{{ __('My Fitness Dashboard') }}</h1>
            <p class="text-sm text-gray-500 mt-1">{{ __('Welcome back, :name. View your active membership, attendance calendar, and payment receipts.', ['name' => auth()->user()->name]) }}</p>
        </div>
        <div class="flex items-center gap-2">
            <a href="{{ route('profile.edit') }}"
               class="inline-flex items-center gap-1.5 px-4 py-2 text-sm font-semibold rounded-xl border border-gray-200 bg-white hover:bg-gray-50 text-gray-700 transition-colors">
                <i data-lucide="user" class="w-4 h-4"></i>
                {{ __('My Profile') }}
            </a>
        </div>
    </div>

    {{-- Top Overview Cards --}}
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-5">
        {{-- Membership Status & Countdown --}}
        <div class="bg-white rounded-2xl p-6 shadow-sm border border-gray-100 flex items-center justify-between">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">{{ __('Current Membership') }}</p>
                <h3 class="text-xl font-bold text-gray-900 mt-1">
                    {{ $activeMembership?->membershipPlan->name ?? __('No Active Plan') }}
                </h3>
                @if($activeMembership)
                    <p class="text-xs font-semibold mt-1 text-emerald-600">
                        {{ __(':days days remaining', ['days' => $daysRemaining]) }}
                    </p>
                @else
                    <p class="text-xs text-gray-400 mt-1">{{ __('Please contact front desk') }}</p>
                @endif
            </div>
            <div class="w-12 h-12 rounded-xl flex items-center justify-center text-white" style="background: linear-gradient(135deg, #22C55E, #16A34A);">
                <i data-lucide="award" class="w-6 h-6"></i>
            </div>
        </div>

        {{-- Due Balance --}}
        <div class="bg-white rounded-2xl p-6 shadow-sm border border-gray-100 flex items-center justify-between">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">{{ __('Pending Balance') }}</p>
                <h3 class="text-2xl font-bold {{ $dueBalance > 0 ? 'text-red-600' : 'text-gray-900' }} mt-1">
                    {{ number_format($dueBalance) }} <span class="text-xs font-normal text-gray-500">PKR</span>
                </h3>
                <p class="text-xs text-gray-500 mt-1">{{ $dueBalance > 0 ? __('Payment due') : __('All dues cleared') }}</p>
            </div>
            <div class="w-12 h-12 rounded-xl flex items-center justify-center text-white {{ $dueBalance > 0 ? 'bg-amber-500' : 'bg-emerald-500' }}">
                <i data-lucide="credit-card" class="w-6 h-6"></i>
            </div>
        </div>

        {{-- Monthly Check-ins --}}
        <div class="bg-white rounded-2xl p-6 shadow-sm border border-gray-100 flex items-center justify-between">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">{{ __('This Month Check-ins') }}</p>
                <h3 class="text-2xl font-bold text-gray-900 mt-1">{{ number_format($monthCheckins) }}</h3>
                <p class="text-xs text-blue-600 mt-1">{{ __('Days trained this month') }}</p>
            </div>
            <div class="w-12 h-12 rounded-xl flex items-center justify-center text-white bg-blue-500">
                <i data-lucide="calendar" class="w-6 h-6"></i>
            </div>
        </div>
    </div>

    {{-- Details Grid: Attendance History & Payment Receipts --}}
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">

        {{-- Personal Attendance History --}}
        <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between" style="background-color: #F8FAFC;">
                <h3 class="text-base font-semibold text-gray-900 flex items-center gap-2">
                    <i data-lucide="calendar-check" class="w-5 h-5 text-emerald-500"></i>
                    {{ __('Recent Check-ins') }}
                </h3>
            </div>
            <div class="p-6">
                @if($attendances->isEmpty())
                    <p class="text-center py-6 text-sm text-gray-500">{{ __('No attendance recorded yet.') }}</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm text-left">
                            <thead class="text-xs uppercase bg-gray-50 text-gray-500 border-b border-gray-100">
                                <tr>
                                    <th class="py-2.5 px-3">{{ __('Date') }}</th>
                                    <th class="py-2.5 px-3">{{ __('Check-In') }}</th>
                                    <th class="py-2.5 px-3">{{ __('Check-Out') }}</th>
                                    <th class="py-2.5 px-3 text-right">{{ __('Status') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @foreach($attendances as $att)
                                <tr>
                                    <td class="py-2.5 px-3 font-medium text-gray-900">
                                        {{ $att->date?->format('Y-m-d') }}
                                    </td>
                                    <td class="py-2.5 px-3 text-gray-600 font-mono text-xs">
                                        {{ $att->check_in_time ?? '-' }}
                                    </td>
                                    <td class="py-2.5 px-3 text-gray-600 font-mono text-xs">
                                        {{ $att->check_out_time ?? '-' }}
                                    </td>
                                    <td class="py-2.5 px-3 text-right">
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold {{ $att->status === 'present' ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-700' }}">
                                            {{ ucfirst($att->status) }}
                                        </span>
                                    </td>
                                </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>

        {{-- Payment Receipts & Invoices --}}
        <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between" style="background-color: #F8FAFC;">
                <h3 class="text-base font-semibold text-gray-900 flex items-center gap-2">
                    <i data-lucide="receipt" class="w-5 h-5 text-emerald-500"></i>
                    {{ __('Fee Payments & Receipts') }}
                </h3>
            </div>
            <div class="p-6">
                @if($payments->isEmpty())
                    <p class="text-center py-6 text-sm text-gray-500">{{ __('No payment records found.') }}</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm text-left">
                            <thead class="text-xs uppercase bg-gray-50 text-gray-500 border-b border-gray-100">
                                <tr>
                                    <th class="py-2.5 px-3">{{ __('Date') }}</th>
                                    <th class="py-2.5 px-3">{{ __('Amount') }}</th>
                                    <th class="py-2.5 px-3">{{ __('Method') }}</th>
                                    <th class="py-2.5 px-3 text-right">{{ __('Receipt') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @foreach($payments as $p)
                                <tr>
                                    <td class="py-2.5 px-3 text-gray-900 font-medium">
                                        {{ $p->payment_date?->format('Y-m-d') }}
                                    </td>
                                    <td class="py-2.5 px-3 font-semibold text-emerald-700">
                                        {{ number_format($p->amount_paid) }} PKR
                                    </td>
                                    <td class="py-2.5 px-3 text-gray-600 capitalize text-xs">
                                        {{ str_replace('_', ' ', $p->payment_method) }}
                                    </td>
                                    <td class="py-2.5 px-3 text-right">
                                        <a href="{{ route('fees.receipt', $p) }}"
                                           target="_blank"
                                           class="inline-flex items-center gap-1 text-xs font-semibold text-emerald-600 hover:text-emerald-700">
                                            <i data-lucide="printer" class="w-3.5 h-3.5"></i>
                                            {{ __('View Receipt') }}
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

</div>
@endsection
