<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-zinc-50 text-zinc-900 antialiased dark:bg-zinc-950 dark:text-zinc-100">
        <div class="flex min-h-svh flex-col">
            <header class="border-b border-zinc-200 bg-white/90 backdrop-blur dark:border-zinc-800 dark:bg-zinc-900/90">
                <div class="mx-auto flex h-16 w-full max-w-4xl items-center justify-between px-4 sm:px-6">
                    <a href="{{ route('home') }}" class="flex items-center gap-2 font-medium" wire:navigate>
                        <x-app-logo />
                    </a>

                    <div class="flex items-center gap-3">
                        <flux:text class="hidden text-xs sm:inline">
                            {{ __('Open daily · MYT') }}
                        </flux:text>
                        @auth
                            <flux:button size="sm" variant="ghost" :href="route('admin.dashboard')" wire:navigate>
                                {{ __('Admin') }}
                            </flux:button>
                        @endauth
                    </div>
                </div>
            </header>

            <main class="mx-auto w-full max-w-4xl flex-1 px-4 py-8 sm:px-6 sm:py-10">
                {{ $slot }}
            </main>

            <footer class="border-t border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-900">
                <div class="mx-auto flex w-full max-w-4xl flex-col gap-1 px-4 py-6 text-center text-xs text-zinc-500 sm:flex-row sm:items-center sm:justify-between sm:px-6 sm:text-left dark:text-zinc-400">
                    <span>&copy; {{ date('Y') }} {{ config('app.name', 'CarWash') }}</span>
                    <span>{{ __('All times shown in Malaysia Time (MYT).') }}</span>
                </div>
            </footer>
        </div>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
