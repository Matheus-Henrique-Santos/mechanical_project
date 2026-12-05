@props([
    'status' => session('status'),
    'error' => session('error'),
])

@if ($status)
    <div role="status" class="mb-6 rounded-xl border border-success-100 bg-success-50 px-4 py-3 text-sm font-medium text-success-700">
        {{ $status }}
    </div>
@endif

@if ($error)
    <div role="alert" class="mb-6 rounded-xl border border-danger-100 bg-danger-50 px-4 py-3 text-sm font-medium text-danger-700">
        {{ $error }}
    </div>
@endif
