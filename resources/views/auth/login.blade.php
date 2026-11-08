@extends('layouts.guest')

@section('title', __('Login'))
@section('meta_description', __('Sign in to your WarmUp Gym Management Dashboard.'))

@section('content')
<div>
    <h2 class="text-2xl font-bold mb-1" style="color: #111827;">{{ __('Sign In') }}</h2>
    <p class="text-sm mb-5" style="color: #6B7280;">{{ __('Select your portal to continue.') }}</p>

    {{-- Session Errors --}}
    @if ($errors->any())
        <div class="mb-4 flex items-start gap-3 p-4 rounded-2xl text-sm" style="background-color: #FEE2E2; color: #DC2626;">
            <svg class="w-5 h-5 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
            </svg>
            <div>
                @foreach ($errors->all() as $error)
                    <p>{{ $error }}</p>
                @endforeach
            </div>
        </div>
    @endif

    @if (session('status'))
        <div class="flash-message mb-4 font-medium text-sm p-4 rounded-xl" style="background-color: #DCFCE7; color: #15803D;">
            {{ session('status') }}
        </div>
    @endif

    @if (session('success'))
        <div class="flash-message mb-4 font-medium text-sm p-4 rounded-xl" style="background-color: #DCFCE7; color: #15803D;">
            {{ session('success') }}
        </div>
    @endif

    @php
        $activePortal = old('portal', ($errors->has('code') ? 'member' : 'owner'));
    @endphp

    {{-- Three Portal Cards --}}
    <div class="grid grid-cols-3 gap-2.5 mb-6">
        {{-- Card 1: Owner --}}
        <button type="button"
                id="tab-owner"
                onclick="selectPortal('owner')"
                class="portal-card flex flex-col items-center justify-center p-3 rounded-2xl border text-center transition-all cursor-pointer {{ $activePortal === 'owner' ? 'border-green-500 bg-green-50/70 text-green-700 shadow-sm' : 'border-gray-200 bg-gray-50/50 hover:bg-gray-100/70 text-gray-600' }}">
            <svg class="w-5 h-5 mb-1.5 {{ $activePortal === 'owner' ? 'text-green-600' : 'text-gray-500' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/>
            </svg>
            <span class="text-xs font-semibold">{{ __('Gym Owner') }}</span>
        </button>

        {{-- Card 2: Staff --}}
        <button type="button"
                id="tab-staff"
                onclick="selectPortal('staff')"
                class="portal-card flex flex-col items-center justify-center p-3 rounded-2xl border text-center transition-all cursor-pointer {{ $activePortal === 'staff' ? 'border-green-500 bg-green-50/70 text-green-700 shadow-sm' : 'border-gray-200 bg-gray-50/50 hover:bg-gray-100/70 text-gray-600' }}">
            <svg class="w-5 h-5 mb-1.5 {{ $activePortal === 'staff' ? 'text-green-600' : 'text-gray-500' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/>
            </svg>
            <span class="text-xs font-semibold">{{ __('Gym Staff') }}</span>
        </button>

        {{-- Card 3: Member --}}
        <button type="button"
                id="tab-member"
                onclick="selectPortal('member')"
                class="portal-card flex flex-col items-center justify-center p-3 rounded-2xl border text-center transition-all cursor-pointer {{ $activePortal === 'member' ? 'border-green-500 bg-green-50/70 text-green-700 shadow-sm' : 'border-gray-200 bg-gray-50/50 hover:bg-gray-100/70 text-gray-600' }}">
            <svg class="w-5 h-5 mb-1.5 {{ $activePortal === 'member' ? 'text-green-600' : 'text-gray-500' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
            </svg>
            <span class="text-xs font-semibold">{{ __('Gym Member') }}</span>
        </button>
    </div>

    <form id="login-form" method="POST" action="{{ route('login') }}" novalidate>
        @csrf
        <input type="hidden" name="portal" id="portal-input" value="{{ $activePortal }}">

        {{-- Email Container (Owner / Staff) --}}
        <div id="email-field-container" class="mb-4 {{ $activePortal === 'member' ? 'hidden' : '' }}">
            <label for="email" class="block text-sm font-medium mb-1.5" style="color: #374151;">
                {{ __('Email Address') }}
            </label>
            <div class="relative">
                <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none">
                    <svg class="w-4.5 h-4.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" style="color: #9CA3AF;">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 12a4 4 0 10-8 0 4 4 0 008 0zm0 0v1.5a2.5 2.5 0 005 0V12a9 9 0 10-9 9m4.5-1.206a8.959 8.959 0 01-4.5 1.207"/>
                    </svg>
                </div>
                <input id="email"
                       name="email"
                       type="email"
                       value="{{ old('email') }}"
                       autocomplete="email"
                       placeholder="{{ __('user@mygym.com') }}"
                       class="w-full pl-10 pr-4 py-3 text-sm border rounded-xl focus:outline-none focus:ring-2 focus:border-transparent
                              {{ $errors->has('email') ? 'border-red-400 bg-red-50' : 'border-gray-200 bg-gray-50 hover:border-gray-300' }}"
                       style="--tw-ring-color: #22C55E;">
            </div>
        </div>

        {{-- Member Code Container (Member) --}}
        <div id="code-field-container" class="mb-4 {{ $activePortal === 'member' ? '' : 'hidden' }}">
            <label for="code" class="block text-sm font-medium mb-1.5" style="color: #374151;">
                {{ __('Member Code') }}
            </label>
            <div class="relative">
                <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none">
                    <svg class="w-4.5 h-4.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" style="color: #9CA3AF;">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V8a2 2 0 00-2-2h-5m-4 0V5a2 2 0 114 0v1m-4 0a2 2 0 104 0m-5 8a2 2 0 100-4 2 2 0 000 4zm0 0c1.306 0 2.417.835 2.83 2M9 14a3.001 3.001 0 00-2.83 2M15 11h3m-3 4h2"/>
                    </svg>
                </div>
                <input id="code"
                       name="code"
                       type="text"
                       value="{{ old('code') }}"
                       autocomplete="username"
                       placeholder="MEM-0001"
                       class="w-full pl-10 pr-4 py-3 text-sm font-mono uppercase tracking-wider border rounded-xl focus:outline-none focus:ring-2 focus:border-transparent
                              {{ $errors->has('code') ? 'border-red-400 bg-red-50' : 'border-gray-200 bg-gray-50 hover:border-gray-300' }}"
                       style="--tw-ring-color: #22C55E;">
            </div>
            <p class="text-xs text-gray-500 mt-1">{{ __('Enter the code provided during gym registration (e.g. MEM-0001).') }}</p>
        </div>

        {{-- Password --}}
        <div class="mb-4">
            <label for="password" class="block text-sm font-medium mb-1.5" style="color: #374151;">
                {{ __('Password') }}
            </label>
            <div class="relative">
                <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none">
                    <svg class="w-4.5 h-4.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" style="color: #9CA3AF;">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                    </svg>
                </div>
                <input id="password"
                       name="password"
                       type="password"
                       required
                       autocomplete="current-password"
                       placeholder="••••••••"
                       class="w-full pl-10 pr-12 py-3 text-sm border rounded-xl focus:outline-none focus:ring-2 focus:border-transparent
                              {{ $errors->has('password') ? 'border-red-400 bg-red-50' : 'border-gray-200 bg-gray-50 hover:border-gray-300' }}"
                       style="--tw-ring-color: #22C55E;">
                {{-- Toggle password visibility --}}
                <button type="button"
                        id="toggle-password"
                        class="absolute inset-y-0 right-0 pr-3.5 flex items-center"
                        style="color: #9CA3AF;">
                    <svg id="eye-icon" class="w-4.5 h-4.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                    </svg>
                </button>
            </div>
        </div>

        {{-- Remember Me + Forgot --}}
        <div class="flex items-center justify-between mb-6">
            <label class="flex items-center gap-2 cursor-pointer">
                <input type="checkbox"
                       name="remember"
                       id="remember"
                       class="w-4 h-4 rounded border-gray-300 text-green-500"
                       style="accent-color: #22C55E;">
                <span class="text-sm" style="color: #6B7280;">{{ __('Remember me') }}</span>
            </label>
            <a href="{{ route('password.request') }}"
               class="text-sm font-medium hover:underline"
               style="color: #22C55E;">
                {{ __('Forgot password?') }}
            </a>
        </div>

        {{-- Submit Button --}}
        <button id="login-btn"
                type="submit"
                class="w-full flex items-center justify-center gap-2 py-3 px-4 rounded-xl text-sm font-semibold text-white shadow-md
                       hover:shadow-lg active:scale-95 transition-all"
                style="background: linear-gradient(135deg, #22C55E, #16A34A);">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 16l-4-4m0 0l4-4m-4 4h14m-5 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h7a3 3 0 013 3v1"/>
            </svg>
            <span id="login-btn-text">{{ __('Sign In') }}</span>
        </button>
    </form>
</div>

<script>
    function selectPortal(portal) {
        const portalInput = document.getElementById('portal-input');
        const emailContainer = document.getElementById('email-field-container');
        const codeContainer = document.getElementById('code-field-container');

        const tabs = {
            owner: document.getElementById('tab-owner'),
            staff: document.getElementById('tab-staff'),
            member: document.getElementById('tab-member'),
        };

        if (portalInput) portalInput.value = portal;

        Object.keys(tabs).forEach(key => {
            const tab = tabs[key];
            if (!tab) return;
            const svg = tab.querySelector('svg');
            if (key === portal) {
                tab.className = 'portal-card flex flex-col items-center justify-center p-3 rounded-2xl border text-center transition-all cursor-pointer border-green-500 bg-green-50/70 text-green-700 shadow-sm';
                if (svg) svg.classList.replace('text-gray-500', 'text-green-600');
            } else {
                tab.className = 'portal-card flex flex-col items-center justify-center p-3 rounded-2xl border text-center transition-all cursor-pointer border-gray-200 bg-gray-50/50 hover:bg-gray-100/70 text-gray-600';
                if (svg) svg.classList.replace('text-green-600', 'text-gray-500');
            }
        });

        if (portal === 'member') {
            if (emailContainer) emailContainer.classList.add('hidden');
            if (codeContainer) codeContainer.classList.remove('hidden');
        } else {
            if (emailContainer) emailContainer.classList.remove('hidden');
            if (codeContainer) codeContainer.classList.add('hidden');
        }
    }

    document.addEventListener('DOMContentLoaded', function () {
        // Toggle password visibility
        const toggleBtn = document.getElementById('toggle-password');
        const pwdInput = document.getElementById('password');
        if (toggleBtn && pwdInput) {
            toggleBtn.addEventListener('click', function () {
                pwdInput.type = pwdInput.type === 'password' ? 'text' : 'password';
            });
        }

        // Prevent double-submit
        const form = document.getElementById('login-form');
        const btn = document.getElementById('login-btn');
        if (form && btn) {
            form.addEventListener('submit', function () {
                btn.disabled = true;
                btn.innerHTML = '<svg class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg> {{ __("Signing in...") }}';
            });
        }
    });
</script>
@endsection
