@props(['member'])

@php
    $user = auth()->user();

    if ($user?->isMember()) {
        $backUrl = route('member.dashboard');
        $backLabel = __('Back to Dashboard');
    } elseif ($user?->isAdmin() || $user?->hasPermission('members.view')) {
        $backUrl = route('members.show', $member);
        $backLabel = __('Back to Member');
    } elseif ($user?->isTrainer()) {
        $backUrl = route('trainer.dashboard');
        $backLabel = __('Back to Dashboard');
    } elseif ($user?->isReceptionist()) {
        $backUrl = route('staff.dashboard');
        $backLabel = __('Back to Dashboard');
    } else {
        $backUrl = route('dashboard');
        $backLabel = __('Back to Dashboard');
    }
@endphp

<a href="{{ $backUrl }}"
   class="inline-flex items-center gap-1.5 text-sm transition-colors hover:opacity-70"
   style="color:#22C55E;">
    <i data-lucide="arrow-left" class="w-4 h-4"></i>
    {{ $backLabel }}
</a>
