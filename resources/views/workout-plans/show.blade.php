@extends('layouts.app')

@section('title', __('Workout Plan Details'))
@section('page_title', __('Workout Plan Details'))

@section('content')
<div class="max-w-4xl mx-auto space-y-6">

    {{-- Back & Actions row --}}
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-2">
        <a href="{{ route('members.show', $workoutPlan->member) }}"
           class="inline-flex items-center gap-1.5 text-sm transition-colors hover:opacity-70"
           style="color:#22C55E;">
            <i data-lucide="arrow-left" class="w-4 h-4"></i>
            {{ __('Back to Member') }}
        </a>
        @if(auth()->user()?->isAdmin() || auth()->user()?->hasPermission('workouts.manage'))
        <a href="{{ route('workout-plans.edit', $workoutPlan) }}"
           class="inline-flex items-center gap-1.5 px-4 py-2 text-sm font-medium rounded-xl border border-gray-200 bg-white hover:bg-gray-50 transition-colors text-gray-700">
            <i data-lucide="pencil" class="w-4 h-4"></i>
            {{ __('Edit Plan') }}
        </a>
        @endif
    </div>

    {{-- Plan Info Card --}}
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-100 flex items-center gap-3" style="background-color:#F8FAFC;">
            <i data-lucide="dumbbell" class="w-5 h-5 text-green-500"></i>
            <h3 class="text-base font-semibold text-gray-900">{{ $workoutPlan->plan_name }}</h3>
            @if($workoutPlan->status === 'active')
                <span class="ml-auto px-2.5 py-1 rounded-full text-xs font-semibold bg-green-100 text-green-700">{{ __('Active') }}</span>
            @elseif($workoutPlan->status === 'completed')
                <span class="ml-auto px-2.5 py-1 rounded-full text-xs font-semibold bg-blue-100 text-blue-700">{{ __('Completed') }}</span>
            @else
                <span class="ml-auto px-2.5 py-1 rounded-full text-xs font-semibold bg-gray-100 text-gray-600">{{ ucfirst($workoutPlan->status) }}</span>
            @endif
        </div>
        <div class="p-6 grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-gray-500 mb-1">{{ __('Member') }}</p>
                <p class="font-medium text-gray-900">{{ $workoutPlan->member->name }}</p>
                <p class="text-xs text-gray-400 font-mono">{{ $workoutPlan->member->code }}</p>
            </div>
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-gray-500 mb-1">{{ __('Fitness Goal') }}</p>
                <p class="font-medium text-gray-900">{{ $workoutPlan->fitness_goal }}</p>
            </div>
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-gray-500 mb-1">{{ __('Start Date') }}</p>
                <p class="font-medium text-gray-900">{{ $workoutPlan->start_date->format('M d, Y') }}</p>
            </div>
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-gray-500 mb-1">{{ __('End Date') }}</p>
                <p class="font-medium text-gray-900">{{ $workoutPlan->end_date ? $workoutPlan->end_date->format('M d, Y') : __('Open-ended') }}</p>
            </div>
            @if($workoutPlan->creator)
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-gray-500 mb-1">{{ __('Created By') }}</p>
                <p class="font-medium text-gray-900">{{ $workoutPlan->creator->name }}</p>
            </div>
            @endif
            @if($workoutPlan->notes)
            <div class="sm:col-span-2">
                <p class="text-xs font-semibold uppercase tracking-wider text-gray-500 mb-1">{{ __('Notes') }}</p>
                <p class="text-gray-700">{{ $workoutPlan->notes }}</p>
            </div>
            @endif
        </div>
    </div>

    {{-- Exercises Table --}}
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-100 flex items-center gap-2" style="background-color:#F8FAFC;">
            <i data-lucide="list" class="w-5 h-5 text-green-500"></i>
            <h3 class="text-base font-semibold text-gray-900">{{ __('Exercises') }}</h3>
            <span class="ml-2 text-xs font-semibold px-2 py-0.5 rounded-full bg-green-100 text-green-700">
                {{ $workoutPlan->exercises->count() }}
            </span>
        </div>
        @if($workoutPlan->exercises->isEmpty())
            <div class="px-6 py-10 text-center text-sm text-gray-500">
                <i data-lucide="dumbbell" class="w-8 h-8 mx-auto mb-2 text-gray-300"></i>
                {{ __('No exercises added yet.') }}
            </div>
        @else
        <div class="overflow-x-auto">
            <table class="w-full text-sm text-left">
                <thead class="bg-gray-50 text-xs uppercase tracking-wider text-gray-500 border-b border-gray-100">
                    <tr>
                        <th class="px-6 py-3.5 font-semibold">#</th>
                        <th class="px-6 py-3.5 font-semibold">{{ __('Exercise') }}</th>
                        <th class="px-6 py-3.5 font-semibold">{{ __('Muscle Group') }}</th>
                        <th class="px-6 py-3.5 font-semibold">{{ __('Sets') }}</th>
                        <th class="px-6 py-3.5 font-semibold">{{ __('Reps') }}</th>
                        <th class="px-6 py-3.5 font-semibold">{{ __('Rest (sec)') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($workoutPlan->exercises->sortBy('order_index') as $exercise)
                    <tr class="hover:bg-gray-50">
                        <td class="px-6 py-3 text-gray-400 text-xs font-mono">{{ $exercise->order_index }}</td>
                        <td class="px-6 py-3 font-medium text-gray-900">{{ $exercise->exercise_name }}</td>
                        <td class="px-6 py-3 text-gray-600">
                            <span class="inline-flex items-center gap-1 text-xs font-semibold px-2.5 py-1 rounded-full bg-purple-100 text-purple-700">
                                {{ $exercise->target_muscle_group }}
                            </span>
                        </td>
                        <td class="px-6 py-3 text-gray-700 font-semibold">{{ $exercise->sets }}</td>
                        <td class="px-6 py-3 text-gray-700">{{ $exercise->reps }}</td>
                        <td class="px-6 py-3 text-gray-500">{{ $exercise->rest_interval ?? '—' }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @endif
    </div>

</div>
@endsection

