@extends('layouts.app')

@section('title', __('Member Dashboard'))

@section('content')
<div class="space-y-6">
    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-gray-900 dark:text-white">{{ __('Member Dashboard') }}</h1>
            <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('Welcome to your personal fitness hub.') }}</p>
        </div>
    </div>

    <div class="p-6 bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700">
        <p class="text-gray-600 dark:text-gray-300">{{ __('Your membership status, attendance logs, and routines will be available here.') }}</p>
    </div>
</div>
@endsection

