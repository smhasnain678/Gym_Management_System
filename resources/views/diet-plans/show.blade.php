@extends('layouts.app')

@section('title', __('Diet Plan Details'))
@section('page_title', __('Diet Plan Details'))

@section('content')
<div class="max-w-4xl mx-auto space-y-6">

    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-2">
        <a href="{{ route('members.show', $dietPlan->member) }}"
           class="inline-flex items-center gap-1.5 text-sm transition-colors hover:opacity-70"
           style="color:#22C55E;">
            <i data-lucide="arrow-left" class="w-4 h-4"></i>
            {{ __('Back to Member') }}
        </a>
        @if(auth()->user()?->isAdmin() || auth()->user()?->hasPermission('diets.manage'))
        <a href="{{ route('diet-plans.edit', $dietPlan) }}"
           class="inline-flex items-center gap-1.5 px-4 py-2 text-sm font-medium rounded-xl border border-gray-200 bg-white hover:bg-gray-50 transition-colors text-gray-700">
            <i data-lucide="pencil" class="w-4 h-4"></i>
            {{ __('Edit Plan') }}
        </a>
        @endif
    </div>

    {{-- Plan Info Card --}}
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-100 flex items-center gap-3" style="background-color:#F8FAFC;">
            <i data-lucide="utensils" class="w-5 h-5 text-orange-500"></i>
            <h3 class="text-base font-semibold text-gray-900">{{ $dietPlan->plan_name }}</h3>
            @if($dietPlan->status === 'active')
                <span class="ml-auto px-2.5 py-1 rounded-full text-xs font-semibold bg-green-100 text-green-700">{{ __('Active') }}</span>
            @elseif($dietPlan->status === 'completed')
                <span class="ml-auto px-2.5 py-1 rounded-full text-xs font-semibold bg-blue-100 text-blue-700">{{ __('Completed') }}</span>
            @else
                <span class="ml-auto px-2.5 py-1 rounded-full text-xs font-semibold bg-gray-100 text-gray-600">{{ ucfirst($dietPlan->status) }}</span>
            @endif
        </div>
        <div class="p-6 grid grid-cols-1 sm:grid-cols-3 gap-4 text-sm">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-gray-500 mb-1">{{ __('Member') }}</p>
                <p class="font-medium text-gray-900">{{ $dietPlan->member->name }}</p>
                <p class="text-xs text-gray-400 font-mono">{{ $dietPlan->member->code }}</p>
            </div>
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-gray-500 mb-1">{{ __('Fitness Goal') }}</p>
                <p class="font-medium text-gray-900">{{ $dietPlan->fitness_goal }}</p>
            </div>
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-gray-500 mb-1">{{ __('Target Calories') }}</p>
                <p class="font-medium text-gray-900">{{ $dietPlan->target_calories ? number_format($dietPlan->target_calories) . ' kcal/day' : '—' }}</p>
            </div>
            @if($dietPlan->protein_grams || $dietPlan->carbs_grams || $dietPlan->fat_grams)
            <div class="sm:col-span-3">
                <p class="text-xs font-semibold uppercase tracking-wider text-gray-500 mb-2">{{ __('Macro Targets') }}</p>
                <div class="flex flex-wrap gap-3">
                    <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-blue-50 text-blue-700 text-xs font-semibold">
                        <i data-lucide="zap" class="w-3.5 h-3.5"></i>
                        {{ __('Protein') }}: {{ $dietPlan->protein_grams ?? 0 }}g
                    </span>
                    <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-amber-50 text-amber-700 text-xs font-semibold">
                        <i data-lucide="wheat" class="w-3.5 h-3.5"></i>
                        {{ __('Carbs') }}: {{ $dietPlan->carbs_grams ?? 0 }}g
                    </span>
                    <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-orange-50 text-orange-700 text-xs font-semibold">
                        <i data-lucide="droplets" class="w-3.5 h-3.5"></i>
                        {{ __('Fat') }}: {{ $dietPlan->fat_grams ?? 0 }}g
                    </span>
                </div>
            </div>
            @endif
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-gray-500 mb-1">{{ __('Start Date') }}</p>
                <p class="font-medium text-gray-900">{{ $dietPlan->start_date->format('M d, Y') }}</p>
            </div>
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-gray-500 mb-1">{{ __('End Date') }}</p>
                <p class="font-medium text-gray-900">{{ $dietPlan->end_date ? $dietPlan->end_date->format('M d, Y') : __('Open-ended') }}</p>
            </div>
            @if($dietPlan->creator)
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-gray-500 mb-1">{{ __('Created By') }}</p>
                <p class="font-medium text-gray-900">{{ $dietPlan->creator->name }}</p>
            </div>
            @endif
            @if($dietPlan->notes)
            <div class="sm:col-span-3">
                <p class="text-xs font-semibold uppercase tracking-wider text-gray-500 mb-1">{{ __('Notes') }}</p>
                <p class="text-gray-700">{{ $dietPlan->notes }}</p>
            </div>
            @endif
        </div>
    </div>

    {{-- Meals Table --}}
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-100 flex items-center gap-2" style="background-color:#F8FAFC;">
            <i data-lucide="list" class="w-5 h-5 text-orange-500"></i>
            <h3 class="text-base font-semibold text-gray-900">{{ __('Meals') }}</h3>
            <span class="ml-2 text-xs font-semibold px-2 py-0.5 rounded-full bg-orange-100 text-orange-700">
                {{ $dietPlan->meals->count() }}
            </span>
        </div>
        @if($dietPlan->meals->isEmpty())
            <div class="px-6 py-10 text-center text-sm text-gray-500">
                <i data-lucide="utensils" class="w-8 h-8 mx-auto mb-2 text-gray-300"></i>
                {{ __('No meals added yet.') }}
            </div>
        @else
        <div class="overflow-x-auto">
            <table class="w-full text-sm text-left">
                <thead class="bg-gray-50 text-xs uppercase tracking-wider text-gray-500 border-b border-gray-100">
                    <tr>
                        <th class="px-6 py-3.5 font-semibold">{{ __('Meal') }}</th>
                        <th class="px-6 py-3.5 font-semibold">{{ __('Timing') }}</th>
                        <th class="px-6 py-3.5 font-semibold">{{ __('Food Items') }}</th>
                        <th class="px-6 py-3.5 font-semibold">{{ __('Portion') }}</th>
                        <th class="px-6 py-3.5 font-semibold">{{ __('Calories') }}</th>
                        <th class="px-6 py-3.5 font-semibold">{{ __('P / C / F') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($dietPlan->meals->sortBy('order_index') as $meal)
                    <tr class="hover:bg-gray-50">
                        <td class="px-6 py-3 font-medium text-gray-900">
                            <span class="inline-flex items-center gap-1.5 text-xs font-semibold px-2.5 py-1 rounded-full bg-orange-100 text-orange-700">
                                {{ $meal->meal_name }}
                            </span>
                        </td>
                        <td class="px-6 py-3 text-gray-500 text-xs">{{ $meal->timing ?? '—' }}</td>
                        <td class="px-6 py-3 text-gray-700 max-w-xs">{{ $meal->food_items ?? '—' }}</td>
                        <td class="px-6 py-3 text-gray-500 text-xs">{{ $meal->portion_size ?? '—' }}</td>
                        <td class="px-6 py-3 text-gray-700 font-semibold">{{ $meal->calories ? number_format($meal->calories) . ' kcal' : '—' }}</td>
                        <td class="px-6 py-3 text-xs text-gray-500">
                            {{ $meal->protein_grams ?? 0 }}g /
                            {{ $meal->carbs_grams ?? 0 }}g /
                            {{ $meal->fat_grams ?? 0 }}g
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @endif
    </div>

</div>
@endsection

