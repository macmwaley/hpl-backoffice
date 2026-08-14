<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title>403 — {{ config('app.name') }}</title>

        {{--
            Bug fix (live LAN testing, round 4): before this existed, any 403
            (from this bug or anything else — a stale tab, a direct URL edit,
            a future authorization gap) dumped the user onto a raw, unstyled
            crash-looking page with no way back into the app. Deliberately a
            standalone page, not <x-app-layout> — an error page shouldn't
            depend on the same navigation/Livewire machinery that a broken
            request might be tangled up with.
        --}}
        @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
            @vite(['resources/css/app.css', 'resources/js/app.js'])
        @endif
    </head>
    <body class="flex min-h-screen flex-col items-center justify-center bg-gray-100 px-4 font-sans text-gray-900 antialiased">
        <div class="w-full max-w-md space-y-4 rounded-lg bg-white p-6 text-center shadow-md sm:p-8">
            <x-application-logo class="mx-auto h-12 w-auto" />

            <div class="space-y-2">
                <p class="text-sm font-semibold uppercase tracking-wide text-brand-600">403 — Forbidden</p>
                <h1 class="text-lg font-semibold text-gray-900">You can't do that right now</h1>
                <p class="text-sm text-gray-600">
                    @if (isset($exception) && $exception->getMessage())
                        {{ $exception->getMessage() }}
                    @else
                        You don't have permission to perform that action, or the document is no longer in a state where it's allowed.
                    @endif
                </p>
            </div>

            <a
                href="{{ route('dashboard') }}"
                wire:navigate
                class="flex min-h-[44px] w-full items-center justify-center rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-white sm:w-auto sm:px-6"
            >
                Back to Dashboard
            </a>
        </div>
    </body>
</html>
