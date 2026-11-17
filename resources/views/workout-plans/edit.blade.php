@extends('layouts.app')

@section('title', __('Edit Workout Plan'))
@section('page_title', __('Edit Workout Plan'))

@section('content')
<div class="max-w-3xl mx-auto space-y-6">

    <div class="flex items-center gap-4">
        <a href="{{ route('members.show', $workoutPlan->member) }}"
           class="inline-flex items-center gap-1.5 text-sm hover:opacity-70 transition-colors"
           style="color:#22C55E;">
            <i data-lucide="arrow-left" class="w-4 h-4"></i>
            {{ __('Back to Member') }}
        </a>
    </div>

    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-100 flex items-center gap-2" style="background-color:#F8FAFC;">
            <i data-lucide="pencil" class="w-5 h-5 text-green-500"></i>
            <h2 class="text-base font-semibold text-gray-900">
                {{ __('Edit Workout Plan') }}: <span class="text-green-600">{{ $workoutPlan->plan_name }}</span>
            </h2>
        </div>

        <form action="{{ route('workout-plans.update', $workoutPlan) }}" method="POST" class="p-6 space-y-6">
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
                    <input type="text" name="plan_name" value="{{ old('plan_name', $workoutPlan->plan_name) }}"
                           class="w-full border border-gray-300 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-green-400 focus:border-transparent"
                           required>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">{{ __('Fitness Goal') }} <span class="text-red-500">*</span></label>
                    <select name="fitness_goal"
                            class="w-full border border-gray-300 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-green-400" required>
                        @foreach(['Bulking', 'Cutting', 'Maintenance'] as $goal)
                        <option value="{{ $goal }}" {{ old('fitness_goal', $workoutPlan->fitness_goal) === $goal ? 'selected' : '' }}>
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
                        <option value="{{ $s }}" {{ old('status', $workoutPlan->status) === $s ? 'selected' : '' }}>
                            {{ ucfirst($s) }}
                        </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">{{ __('Start Date') }} <span class="text-red-500">*</span></label>
                    <input type="date" name="start_date"
                           value="{{ old('start_date', $workoutPlan->start_date->toDateString()) }}"
                           class="w-full border border-gray-300 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-green-400" required>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">{{ __('End Date') }}</label>
                    <input type="date" name="end_date"
                           value="{{ old('end_date', $workoutPlan->end_date?->toDateString()) }}"
                           class="w-full border border-gray-300 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-green-400">
                </div>

                <div class="sm:col-span-2">
                    <label class="block text-sm font-medium text-gray-700 mb-1">{{ __('Notes') }}</label>
                    <textarea name="notes" rows="3"
                              class="w-full border border-gray-300 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-green-400">{{ old('notes', $workoutPlan->notes) }}</textarea>
                </div>
            </div>

            {{-- Exercises --}}
            <div>
                <div class="flex items-center justify-between mb-3">
                    <h3 class="text-sm font-semibold text-gray-700 flex items-center gap-2">
                        <i data-lucide="list" class="w-4 h-4 text-green-500"></i>
                        {{ __('Exercises') }}
                        <span class="text-xs font-normal text-gray-400">({{ __('existing rows will be replaced on save') }})</span>
                    </h3>
                    <button type="button" id="add-exercise-btn"
                            class="inline-flex items-center gap-1 text-xs font-semibold text-green-600 hover:text-green-700 border border-green-200 rounded-lg px-3 py-1.5 hover:bg-green-50 transition-colors">
                        <i data-lucide="plus" class="w-3.5 h-3.5"></i>
                        {{ __('Add Row') }}
                    </button>
                </div>
                <div id="exercises-container" class="space-y-3">
                    @foreach($workoutPlan->exercises->sortBy('order_index') as $i => $exercise)
                    <div class="exercise-row flex flex-wrap gap-3 items-end bg-gray-50 border border-gray-200 rounded-xl p-4">
                        <input type="hidden" name="exercises[{{ $i }}][order_index]" value="{{ $exercise->order_index }}">
                        <div class="flex-1 min-w-[180px]">
                            <label class="block text-xs font-medium text-gray-600 mb-1">{{ __('Exercise Name') }} *</label>
                            <input type="text" name="exercises[{{ $i }}][exercise_name]" value="{{ $exercise->exercise_name }}"
                                   class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-green-400" required>
                        </div>
                        <div class="w-36">
                            <label class="block text-xs font-medium text-gray-600 mb-1">{{ __('Muscle Group') }}</label>
                            <select name="exercises[{{ $i }}][target_muscle_group]"
                                    class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-green-400">
                                @foreach(['Chest','Back','Legs','Shoulders','Arms','Core','General'] as $mg)
                                <option value="{{ $mg }}" {{ $exercise->target_muscle_group === $mg ? 'selected' : '' }}>{{ $mg }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="w-20">
                            <label class="block text-xs font-medium text-gray-600 mb-1">{{ __('Sets') }}</label>
                            <input type="number" name="exercises[{{ $i }}][sets]" value="{{ $exercise->sets }}" min="1" max="50"
                                   class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-green-400">
                        </div>
                        <div class="w-24">
                            <label class="block text-xs font-medium text-gray-600 mb-1">{{ __('Reps') }}</label>
                            <input type="text" name="exercises[{{ $i }}][reps]" value="{{ $exercise->reps }}"
                                   class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-green-400">
                        </div>
                        <div class="w-28">
                            <label class="block text-xs font-medium text-gray-600 mb-1">{{ __('Rest (sec)') }}</label>
                            <input type="number" name="exercises[{{ $i }}][rest_interval]" value="{{ $exercise->rest_interval }}" min="0" max="600"
                                   class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-green-400">
                        </div>
                        <div class="flex items-end">
                            <button type="button" onclick="this.closest('.exercise-row').remove()"
                                    class="p-2 rounded-lg text-red-400 hover:text-red-600 hover:bg-red-50 transition-colors">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                            </button>
                        </div>
                    </div>
                    @endforeach
                </div>
            </div>

            <div class="flex items-center justify-end gap-3 pt-4 border-t border-gray-100">
                <a href="{{ route('members.show', $workoutPlan->member) }}"
                   class="px-5 py-2.5 text-sm font-medium rounded-xl border border-gray-200 text-gray-700 hover:bg-gray-50 transition-colors">
                    {{ __('Cancel') }}
                </a>
                <button type="submit"
                        class="px-5 py-2.5 text-sm font-semibold rounded-xl text-white transition-colors"
                        style="background-color:#22C55E;">
                    {{ __('Update Plan') }}
                </button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
(function() {
    const muscleGroups = ['Chest','Back','Legs','Shoulders','Arms','Core','General'];
    let exerciseIndex = {{ $workoutPlan->exercises->count() }};

    function buildExerciseRow(idx) {
        const muscleOptions = muscleGroups.map(g =>
            `<option value="${g}">${g}</option>`
        ).join('');
        return `<div class="exercise-row flex flex-wrap gap-3 items-end bg-gray-50 border border-gray-200 rounded-xl p-4">
            <input type="hidden" name="exercises[${idx}][order_index]" value="${idx + 1}">
            <div class="flex-1 min-w-[180px]">
                <label class="block text-xs font-medium text-gray-600 mb-1">Exercise Name *</label>
                <input type="text" name="exercises[${idx}][exercise_name]" placeholder="e.g. Barbell Squat"
                       class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-green-400" required>
            </div>
            <div class="w-36">
                <label class="block text-xs font-medium text-gray-600 mb-1">Muscle Group</label>
                <select name="exercises[${idx}][target_muscle_group]"
                        class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-green-400">
                    ${muscleOptions}
                </select>
            </div>
            <div class="w-20">
                <label class="block text-xs font-medium text-gray-600 mb-1">Sets</label>
                <input type="number" name="exercises[${idx}][sets]" value="3" min="1" max="50"
                       class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-green-400">
            </div>
            <div class="w-24">
                <label class="block text-xs font-medium text-gray-600 mb-1">Reps</label>
                <input type="text" name="exercises[${idx}][reps]" value="10"
                       class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-green-400">
            </div>
            <div class="w-28">
                <label class="block text-xs font-medium text-gray-600 mb-1">Rest (sec)</label>
                <input type="number" name="exercises[${idx}][rest_interval]" value="60" min="0" max="600"
                       class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-green-400">
            </div>
            <div class="flex items-end">
                <button type="button" onclick="this.closest('.exercise-row').remove()"
                        class="p-2 rounded-lg text-red-400 hover:text-red-600 hover:bg-red-50 transition-colors">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
        </div>`;
    }

    document.getElementById('add-exercise-btn').addEventListener('click', function() {
        document.getElementById('exercises-container').insertAdjacentHTML('beforeend', buildExerciseRow(exerciseIndex++));
        if (window.lucide) lucide.createIcons();
    });
})();
</script>
@endpush
@endsection

