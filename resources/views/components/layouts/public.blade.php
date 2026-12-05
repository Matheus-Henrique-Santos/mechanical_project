@props(['title', 'workshop'])

<!DOCTYPE html>
<html lang="pt-BR" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <title>{{ $title }} · {{ $workshop->name }}</title>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-full bg-ink-50">
    <header class="bg-brand-900 text-white">
        <div class="mx-auto flex max-w-3xl items-center justify-between gap-4 px-4 py-5 sm:px-6">
            <div>
                <p class="text-lg font-semibold tracking-tight">{{ $workshop->name }}</p>
                @if ($workshop->formattedPhone())
                    <a href="tel:+55{{ $workshop->phone }}" class="text-sm text-brand-100 hover:text-white">{{ $workshop->formattedPhone() }}</a>
                @endif
            </div>
            <x-logo class="text-sm text-brand-100 [&>span:first-child]:size-7 [&>span:first-child]:bg-white/15" />
        </div>
    </header>

    <main class="mx-auto max-w-3xl px-4 py-8 sm:px-6 sm:py-10">
        {{ $slot }}
    </main>
</body>
</html>
