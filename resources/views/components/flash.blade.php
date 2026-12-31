@props([
    'status' => null,
    'error' => null,
    // Livewire screens pass $feedbackTurn: a new message is a new element, so it is announced
    // even when the text repeats, and a refusal comes into view on a long page.
    'turn' => null,
    // A notice that asks for something (ShowsFeedback::$noticeAsks) comes into view as well.
    'asks' => false,
])

@if ($status)
    <div role="status" @if ($turn !== null) wire:key="flash-{{ $turn }}" @endif @if ($turn !== null && $asks) data-asks x-data x-init="$nextTick(() => $el.scrollIntoView({ block: 'nearest' }))" @endif class="mb-6 scroll-mt-4 rounded-xl border border-success-100 bg-success-50 px-4 py-3 text-sm font-medium text-success-700">
        {{ $status }}
    </div>
@endif

@if ($error)
    <div role="alert" @if ($turn !== null) wire:key="flash-{{ $turn }}" x-data x-init="$nextTick(() => $el.scrollIntoView({ block: 'nearest' }))" @endif class="mb-6 scroll-mt-4 rounded-xl border border-danger-100 bg-danger-50 px-4 py-3 text-sm font-medium text-danger-700">
        {{ $error }}
    </div>
@endif
