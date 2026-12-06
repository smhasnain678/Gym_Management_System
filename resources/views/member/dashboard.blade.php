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
            <div class="px-6 py-4 bg-gray-50 border-b border-gray-100 flex items-center justify-between">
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
            <div class="px-6 py-4 bg-gray-50 border-b border-gray-100 flex items-center justify-between">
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

    {{-- Workout & Diet Previews (PRD 9.4) --}}
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">

        {{-- Active Workout Routine Card --}}
        <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
            <div class="px-6 py-4 bg-gray-50 border-b border-gray-100 flex items-center justify-between">
                <h3 class="text-base font-semibold text-gray-900 flex items-center gap-2">
                    <i data-lucide="dumbbell" class="w-5 h-5 text-emerald-500"></i>
                    {{ __('Active Workout Routine') }}
                </h3>
                @if($activeWorkoutPlan)
                    <a href="{{ route('workout-plans.show', $activeWorkoutPlan) }}"
                       class="text-xs font-semibold text-emerald-600 hover:text-emerald-700 inline-flex items-center gap-1">
                        {{ __('View Routine') }} <i data-lucide="arrow-right" class="w-3.5 h-3.5"></i>
                    </a>
                @endif
            </div>

            <div class="p-6">
                @if($activeWorkoutPlan)
                    <div class="mb-4">
                        <div class="flex items-center justify-between">
                            <h4 class="text-base font-bold text-gray-900">{{ $activeWorkoutPlan->plan_name }}</h4>
                            <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-700">
                                {{ $activeWorkoutPlan->fitness_goal }}
                            </span>
                        </div>
                        <p class="text-xs text-gray-500 mt-1">
                            {{ __('Started') }} {{ $activeWorkoutPlan->start_date->format('M d, Y') }}
                            @if($activeWorkoutPlan->end_date)
                                · {{ __('Target completion') }} {{ $activeWorkoutPlan->end_date->format('M d, Y') }}
                            @endif
                        </p>
                    </div>

                    @if($activeWorkoutPlan->exercises->isEmpty())
                        <p class="text-xs text-gray-400">{{ __('No exercises listed in this routine yet.') }}</p>
                    @else
                        <div class="space-y-2">
                            @foreach($activeWorkoutPlan->exercises->sortBy('order_index')->take(5) as $ex)
                            <div class="flex items-center justify-between gap-2 py-2 px-3 bg-gray-50 rounded-xl text-xs">
                                <div class="flex flex-wrap items-center gap-2 min-w-0">
                                    <span class="w-5 h-5 rounded-full bg-emerald-100 text-emerald-700 flex items-center justify-center font-bold text-[10px] shrink-0">
                                        {{ $ex->order_index }}
                                    </span>
                                    <span class="font-semibold text-gray-800">{{ $ex->exercise_name }}</span>
                                    <span class="inline-flex items-center text-[10px] font-semibold px-2 py-0.5 rounded-full bg-purple-100 text-purple-700 whitespace-nowrap">
                                        {{ $ex->target_muscle_group }}
                                    </span>
                                </div>
                                <span class="font-medium text-gray-600 shrink-0 whitespace-nowrap">
                                    {{ $ex->sets }} sets × {{ $ex->reps }}
                                </span>
                            </div>
                            @endforeach
                            @if($activeWorkoutPlan->exercises->count() > 5)
                            <p class="text-center text-xs text-gray-400 pt-1">
                                {{ __('+ :count more exercises', ['count' => $activeWorkoutPlan->exercises->count() - 5]) }}
                            </p>
                            @endif
                        </div>
                    @endif
                @else
                    <div class="text-center py-8">
                        <i data-lucide="dumbbell" class="w-10 h-10 mx-auto text-gray-300 mb-2"></i>
                        <p class="text-sm font-medium text-gray-600">{{ __('No active workout routine') }}</p>
                        <p class="text-xs text-gray-400 mt-1">{{ __('Ask your assigned trainer to set up your routine.') }}</p>
                    </div>
                @endif
            </div>
        </div>

        {{-- Active Diet Schedule Card --}}
        <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
            <div class="px-6 py-4 bg-gray-50 border-b border-gray-100 flex items-center justify-between">
                <h3 class="text-base font-semibold text-gray-900 flex items-center gap-2">
                    <i data-lucide="utensils" class="w-5 h-5 text-orange-500"></i>
                    {{ __('Active Diet Schedule') }}
                </h3>
                @if($activeDietPlan)
                    <a href="{{ route('diet-plans.show', $activeDietPlan) }}"
                       class="text-xs font-semibold text-emerald-600 hover:text-emerald-700 inline-flex items-center gap-1">
                        {{ __('View Schedule') }} <i data-lucide="arrow-right" class="w-3.5 h-3.5"></i>
                    </a>
                @endif
            </div>

            <div class="p-6">
                @if($activeDietPlan)
                    <div class="mb-4">
                        <div class="flex items-center justify-between">
                            <h4 class="text-base font-bold text-gray-900">{{ $activeDietPlan->plan_name }}</h4>
                            <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-orange-100 text-orange-700">
                                {{ $activeDietPlan->fitness_goal }}
                            </span>
                        </div>
                        <div class="flex flex-wrap items-center gap-3 text-xs text-gray-500 mt-1.5">
                            @if($activeDietPlan->target_calories)
                                <span class="font-semibold text-gray-700">{{ number_format($activeDietPlan->target_calories) }} kcal</span>
                            @endif
                            @if($activeDietPlan->protein_grams)
                                <span>P: {{ $activeDietPlan->protein_grams }}g</span>
                            @endif
                            @if($activeDietPlan->carbs_grams)
                                <span>C: {{ $activeDietPlan->carbs_grams }}g</span>
                            @endif
                            @if($activeDietPlan->fat_grams)
                                <span>F: {{ $activeDietPlan->fat_grams }}g</span>
                            @endif
                        </div>
                    </div>

                    @if($activeDietPlan->meals->isEmpty())
                        <p class="text-xs text-gray-400">{{ __('No meals configured in this diet schedule yet.') }}</p>
                    @else
                        <div class="space-y-2">
                            @foreach($activeDietPlan->meals->sortBy('order_index')->take(5) as $meal)
                            <div class="flex items-center justify-between py-2 px-3 bg-gray-50 rounded-xl text-xs">
                                <div>
                                    <div class="flex items-center gap-2">
                                        <span class="font-semibold text-gray-800">{{ $meal->meal_name }}</span>
                                        @if($meal->timing)
                                            <span class="text-[10px] text-gray-400">{{ $meal->timing }}</span>
                                        @endif
                                    </div>
                                    @if($meal->food_items)
                                        <p class="text-[11px] text-gray-500 truncate max-w-xs mt-0.5">{{ $meal->food_items }}</p>
                                    @endif
                                </div>
                                @if($meal->calories)
                                    <span class="font-medium text-gray-600 flex-shrink-0">
                                        {{ $meal->calories }} kcal
                                    </span>
                                @endif
                            </div>
                            @endforeach
                            @if($activeDietPlan->meals->count() > 5)
                            <p class="text-center text-xs text-gray-400 pt-1">
                                {{ __('+ :count more meals', ['count' => $activeDietPlan->meals->count() - 5]) }}
                            </p>
                            @endif
                        </div>
                    @endif
                @else
                    <div class="text-center py-8">
                        <i data-lucide="utensils" class="w-10 h-10 mx-auto text-gray-300 mb-2"></i>
                        <p class="text-sm font-medium text-gray-600">{{ __('No active diet schedule') }}</p>
                        <p class="text-xs text-gray-400 mt-1">{{ __('Ask your assigned trainer or admin to assign a diet plan.') }}</p>
                    </div>
                @endif
            </div>
        </div>

    </div>

</div>
@endsection
