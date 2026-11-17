@extends('layouts.app')

@section('title', __('Edit Diet Plan'))
@section('page_title', __('Edit Diet Plan'))

@section('content')
<div class="max-w-3xl mx-auto space-y-6">

    <div class="flex items-center gap-4">
        <a href="{{ route('members.show', $dietPlan->member) }}"
           class="inline-flex items-center gap-1.5 text-sm hover:opacity-70 transition-colors"
           style="color:#22C55E;">
            <i data-lucide="arrow-left" class="w-4 h-4"></i>
            {{ __('Back to Member') }}
        </a>
    </div>

    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-100 flex items-center gap-2" style="background-color:#F8FAFC;">
            <i data-lucide="pencil" class="w-5 h-5 text-orange-500"></i>
            <h2 class="text-base font-semibold text-gray-900">
                {{ __('Edit Diet Plan') }}: <span class="text-orange-600">{{ $dietPlan->plan_name }}</span>
            </h2>
        </div>

        <form action="{{ route('diet-plans.update', $dietPlan) }}" method="POST" class="p-6 space-y-6">
            @csrf
            @method('PUT')

            @if($errors->any())
            <div class="rounded-xl bg-red-50 border border-red-200 p-4 text-sm text-red-700">
                <ul class="list-disc list-inside space-y-1">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
            @endif

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                <div class="sm:col-span-2">
                    <label class="block text-sm font-medium text-gray-700 mb-1">{{ __('Plan Name') }} <span class="text-red-500">*</span></label>
                    <input type="text" name="plan_name" value="{{ old('plan_name', $dietPlan->plan_name) }}"
                           class="w-full border border-gray-300 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-green-400 focus:border-transparent"
                           required>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">{{ __('Fitness Goal') }} <span class="text-red-500">*</span></label>
                    <select name="fitness_goal"
                            class="w-full border border-gray-300 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-green-400" required>
                        @foreach(['Bulking', 'Cutting', 'Maintenance'] as $goal)
                        <option value="{{ $goal }}" {{ old('fitness_goal', $dietPlan->fitness_goal) === $goal ? 'selected' : '' }}>
                            {{ __($goal) }}
                        </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">{{ __('Status') }} <span class="text-red-500">*</span></label>
                    <select name="status"
                            class="w-full border border-gray-300 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-green-400" required>
                        @foreach(['active', 'inactive', 'completed'] as $s)
                        <option value="{{ $s }}" {{ old('status', $dietPlan->status) === $s ? 'selected' : '' }}>
                            {{ ucfirst($s) }}
                        </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">{{ __('Target Daily Calories (kcal)') }}</label>
                    <input type="number" name="target_calories" value="{{ old('target_calories', $dietPlan->target_calories) }}" min="0" max="10000"
                           class="w-full border border-gray-300 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-green-400">
                </div>

                <div class="grid grid-cols-3 gap-2">
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">{{ __('Protein (g)') }}</label>
                        <input type="number" name="protein_grams" value="{{ old('protein_grams', $dietPlan->protein_grams) }}" min="0" max="1000"
                               class="w-full border border-gray-300 rounded-xl px-3 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-green-400">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">{{ __('Carbs (g)') }}</label>
                        <input type="number" name="carbs_grams" value="{{ old('carbs_grams', $dietPlan->carbs_grams) }}" min="0" max="1000"
                               class="w-full border border-gray-300 rounded-xl px-3 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-green-400">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">{{ __('Fat (g)') }}</label>
                        <input type="number" name="fat_grams" value="{{ old('fat_grams', $dietPlan->fat_grams) }}" min="0" max="1000"
                               class="w-full border border-gray-300 rounded-xl px-3 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-green-400">
                    </div>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">{{ __('Start Date') }} <span class="text-red-500">*</span></label>
                    <input type="date" name="start_date"
                           value="{{ old('start_date', $dietPlan->start_date->toDateString()) }}"
                           class="w-full border border-gray-300 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-green-400" required>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">{{ __('End Date') }}</label>
                    <input type="date" name="end_date"
                           value="{{ old('end_date', $dietPlan->end_date?->toDateString()) }}"
                           class="w-full border border-gray-300 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-green-400">
                </div>

                <div class="sm:col-span-2">
                    <label class="block text-sm font-medium text-gray-700 mb-1">{{ __('Notes & Hydration Guidelines') }}</label>
                    <textarea name="notes" rows="3"
                              class="w-full border border-gray-300 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-green-400">{{ old('notes', $dietPlan->notes) }}</textarea>
                </div>
            </div>

            {{-- Meals Section --}}
            <div>
                <div class="flex items-center justify-between mb-3">
                    <h3 class="text-sm font-semibold text-gray-700 flex items-center gap-2">
                        <i data-lucide="utensils" class="w-4 h-4 text-orange-500"></i>
                        {{ __('Meals & Timing') }}
                        <span class="text-xs font-normal text-gray-400">({{ __('existing rows will be replaced on save') }})</span>
                    </h3>
                    <button type="button" id="add-meal-btn"
                            class="inline-flex items-center gap-1 text-xs font-semibold text-orange-600 hover:text-orange-700 border border-orange-200 rounded-lg px-3 py-1.5 hover:bg-orange-50 transition-colors">
                        <i data-lucide="plus" class="w-3.5 h-3.5"></i>
                        {{ __('Add Row') }}
                    </button>
                </div>
                <div id="meals-container" class="space-y-4">
                    @foreach($dietPlan->meals->sortBy('order_index') as $i => $meal)
                    <div class="meal-row bg-gray-50 border border-gray-200 rounded-xl p-4 space-y-3">
                        <input type="hidden" name="meals[{{ $i }}][order_index]" value="{{ $meal->order_index }}">
                        <div class="flex flex-wrap gap-3 items-end">
                            <div class="w-44">
                                <label class="block text-xs font-medium text-gray-600 mb-1">{{ __('Meal Name') }} *</label>
                                <select name="meals[{{ $i }}][meal_name]"
                                        class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-green-400" required>
                                    @foreach(['Breakfast', 'Morning Snack', 'Lunch', 'Pre-Workout', 'Post-Workout', 'Dinner', 'Evening Snack'] as $mn)
                                    <option value="{{ $mn }}" {{ $meal->meal_name === $mn ? 'selected' : '' }}>{{ $mn }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="w-36">
                                <label class="block text-xs font-medium text-gray-600 mb-1">{{ __('Timing') }}</label>
                                <input type="text" name="meals[{{ $i }}][timing]" value="{{ $meal->timing }}" placeholder="e.g. 08:30 AM"
                                       class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-green-400">
                            </div>
                            <div class="w-32">
                                <label class="block text-xs font-medium text-gray-600 mb-1">{{ __('Portion Size') }}</label>
                                <input type="text" name="meals[{{ $i }}][portion_size]" value="{{ $meal->portion_size }}" placeholder="e.g. 1 bowl"
                                       class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-green-400">
                            </div>
                            <div class="w-24">
                                <label class="block text-xs font-medium text-gray-600 mb-1">{{ __('Calories') }}</label>
                                <input type="number" name="meals[{{ $i }}][calories]" value="{{ $meal->calories }}" placeholder="kcal" min="0"
                                       class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-green-400">
                            </div>
                            <div class="flex-1 flex gap-2">
                                <div>
                                    <label class="block text-xs font-medium text-gray-600 mb-1">P(g)</label>
                                    <input type="number" name="meals[{{ $i }}][protein_grams]" value="{{ $meal->protein_grams }}" min="0"
                                           class="w-16 border border-gray-300 rounded-lg px-2 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-green-400">
                                </div>
                                <div>
                                    <label class="block text-xs font-medium text-gray-600 mb-1">C(g)</label>
                                    <input type="number" name="meals[{{ $i }}][carbs_grams]" value="{{ $meal->carbs_grams }}" min="0"
                                           class="w-16 border border-gray-300 rounded-lg px-2 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-green-400">
                                </div>
                                <div>
                                    <label class="block text-xs font-medium text-gray-600 mb-1">F(g)</label>
                                    <input type="number" name="meals[{{ $i }}][fat_grams]" value="{{ $meal->fat_grams }}" min="0"
                                           class="w-16 border border-gray-300 rounded-lg px-2 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-green-400">
                                </div>
                            </div>
                            <div class="flex items-end">
                                <button type="button" onclick="this.closest('.meal-row').remove()"
                                        class="p-2 rounded-lg text-red-400 hover:text-red-600 hover:bg-red-50 transition-colors" title="Remove">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                                </button>
                            </div>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">{{ __('Food Items & Ingredients') }}</label>
                            <input type="text" name="meals[{{ $i }}][food_items]" value="{{ $meal->food_items }}"
                                   class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-green-400">
                        </div>
                    </div>
                    @endforeach
                </div>
            </div>

            <div class="flex items-center justify-end gap-3 pt-4 border-t border-gray-100">
                <a href="{{ route('members.show', $dietPlan->member) }}"
                   class="px-5 py-2.5 text-sm font-medium rounded-xl border border-gray-200 text-gray-700 hover:bg-gray-50 transition-colors">
                    {{ __('Cancel') }}
                </a>
                <button type="submit"
                        class="px-5 py-2.5 text-sm font-semibold rounded-xl text-white transition-colors"
                        style="background-color:#22C55E;">
                    {{ __('Update Diet Plan') }}
                </button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
(function() {
    const defaultMeals = ['Breakfast', 'Morning Snack', 'Lunch', 'Pre-Workout', 'Post-Workout', 'Dinner', 'Evening Snack'];
    let mealIndex = {{ $dietPlan->meals->count() }};

    function buildMealRow(idx) {
        const mealOptions = defaultMeals.map(m =>
            `<option value="${m}">${m}</option>`
        ).join('');

        return `<div class="meal-row bg-gray-50 border border-gray-200 rounded-xl p-4 space-y-3">
            <input type="hidden" name="meals[${idx}][order_index]" value="${idx + 1}">
            <div class="flex flex-wrap gap-3 items-end">
                <div class="w-44">
                    <label class="block text-xs font-medium text-gray-600 mb-1">Meal Name *</label>
                    <select name="meals[${idx}][meal_name]"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-green-400" required>
                        ${mealOptions}
                    </select>
                </div>
                <div class="w-36">
                    <label class="block text-xs font-medium text-gray-600 mb-1">Timing</label>
                    <input type="text" name="meals[${idx}][timing]" placeholder="e.g. 08:30 AM"
                           class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-green-400">
                </div>
                <div class="w-32">
                    <label class="block text-xs font-medium text-gray-600 mb-1">Portion Size</label>
                    <input type="text" name="meals[${idx}][portion_size]" placeholder="e.g. 1 bowl / 200g"
                           class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-green-400">
                </div>
                <div class="w-24">
                    <label class="block text-xs font-medium text-gray-600 mb-1">Calories</label>
                    <input type="number" name="meals[${idx}][calories]" placeholder="kcal" min="0"
                           class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-green-400">
                </div>
                <div class="flex-1 flex gap-2">
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">P(g)</label>
                        <input type="number" name="meals[${idx}][protein_grams]" min="0"
                               class="w-16 border border-gray-300 rounded-lg px-2 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-green-400">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">C(g)</label>
                        <input type="number" name="meals[${idx}][carbs_grams]" min="0"
                               class="w-16 border border-gray-300 rounded-lg px-2 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-green-400">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">F(g)</label>
                        <input type="number" name="meals[${idx}][fat_grams]" min="0"
                               class="w-16 border border-gray-300 rounded-lg px-2 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-green-400">
                    </div>
                </div>
                <div class="flex items-end">
                    <button type="button" onclick="this.closest('.meal-row').remove()"
                            class="p-2 rounded-lg text-red-400 hover:text-red-600 hover:bg-red-50 transition-colors" title="Remove">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Food Items & Ingredients</label>
                <input type="text" name="meals[${idx}][food_items]" placeholder="e.g. 4 boiled eggs, 2 slices whole wheat bread"
                       class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-green-400">
            </div>
        </div>`;
    }

    document.getElementById('add-meal-btn').addEventListener('click', function() {
        document.getElementById('meals-container').insertAdjacentHTML('beforeend', buildMealRow(mealIndex++));
        if (window.lucide) lucide.createIcons();
    });
})();
</script>
@endpush
@endsection

