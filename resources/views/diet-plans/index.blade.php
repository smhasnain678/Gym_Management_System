@extends('layouts.app')

@section('title', __('Diet Plans'))
@section('page_title', __('Diet Plans'))

@section('content')
<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-gray-900">{{ __('Diet & Nutrition Plans') }}</h1>
            <p class="text-sm text-gray-500 mt-1">{{ __('Member-specific nutrition prescriptions and meal schedules.') }}</p>
        </div>
    </div>

    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm text-left">
                <thead class="bg-gray-50 text-xs uppercase tracking-wider text-gray-500 border-b border-gray-100">
                    <tr>
                        <th class="px-6 py-3.5 font-semibold">{{ __('Member') }}</th>
                        <th class="px-6 py-3.5 font-semibold">{{ __('Plan Name') }}</th>
                        <th class="px-6 py-3.5 font-semibold">{{ __('Goal') }}</th>
                        <th class="px-6 py-3.5 font-semibold">{{ __('Meals') }}</th>
                        <th class="px-6 py-3.5 font-semibold">{{ __('Calories') }}</th>
                        <th class="px-6 py-3.5 font-semibold">{{ __('Period') }}</th>
                        <th class="px-6 py-3.5 font-semibold">{{ __('Status') }}</th>
                        <th class="px-6 py-3.5 font-semibold text-right">{{ __('Actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($plans as $plan)
                    <tr class="hover:bg-gray-50 transition-colors">
                        <td class="px-6 py-4 font-medium text-gray-900">
                            <a href="{{ route('members.show', $plan->member) }}" class="hover:text-green-600 transition-colors">
                                {{ $plan->member->name }}
                            </a>
                            <span class="block text-xs text-gray-400 font-mono">{{ $plan->member->code }}</span>
                        </td>
                        <td class="px-6 py-4 font-semibold text-gray-800">
                            {{ $plan->plan_name }}
                        </td>
                        <td class="px-6 py-4 text-gray-600">
                            {{ $plan->fitness_goal }}
                        </td>
                        <td class="px-6 py-4 text-gray-600">
                            <span class="inline-flex items-center gap-1 text-xs font-semibold px-2.5 py-1 rounded-full bg-orange-100 text-orange-700">
                                <i data-lucide="utensils" class="w-3.5 h-3.5"></i>
                                {{ $plan->meals->count() }} {{ __('meals') }}
                            </span>
                        </td>
                        <td class="px-6 py-4 text-gray-600 text-xs">
                            @if($plan->target_calories)
                                {{ number_format($plan->target_calories) }} kcal
                            @else
                                —
                            @endif
                        </td>
                        <td class="px-6 py-4 text-xs text-gray-500">
                            {{ $plan->start_date->format('M d, Y') }}
                            @if($plan->end_date)
                                — {{ $plan->end_date->format('M d, Y') }}
                            @endif
                        </td>
                        <td class="px-6 py-4">
                            @if($plan->status === 'active')
                                <span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-green-100 text-green-700">{{ __('Active') }}</span>
                            @elseif($plan->status === 'completed')
                                <span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-blue-100 text-blue-700">{{ __('Completed') }}</span>
                            @else
                                <span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-gray-100 text-gray-600">{{ ucfirst($plan->status) }}</span>
                            @endif
                        </td>
                        <td class="px-6 py-4 text-right">
                            <div class="flex items-center justify-end gap-2">
                                <a href="{{ route('diet-plans.show', $plan) }}"
                                   class="p-1.5 rounded-lg hover:bg-gray-100 text-gray-600 hover:text-green-600 transition-colors"
                                   title="{{ __('View Plan') }}">
                                    <i data-lucide="eye" class="w-4 h-4"></i>
                                </a>
                                <a href="{{ route('diet-plans.edit', $plan) }}"
                                   class="p-1.5 rounded-lg hover:bg-gray-100 text-gray-600 hover:text-blue-600 transition-colors"
                                   title="{{ __('Edit Plan') }}">
                                    <i data-lucide="pencil" class="w-4 h-4"></i>
                                </a>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="8" class="px-6 py-12 text-center text-sm text-gray-500">
                            <i data-lucide="utensils" class="w-8 h-8 mx-auto mb-2 text-gray-400"></i>
                            {{ __('No diet plans found.') }}
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($plans->hasPages())
        <div class="px-6 py-4 border-t border-gray-100">
            {{ $plans->links() }}
        </div>
        @endif
    </div>
</div>
@endsection

