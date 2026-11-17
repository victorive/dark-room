<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="description" content="Generate images and pay exactly what each one costs.">
        <meta name="color-scheme" content="light dark">

        <link rel="icon" href="/favicon.svg" type="image/svg+xml">

        @vite(['resources/css/app.css', 'resources/js/app.ts', "resources/js/pages/{$page['component']}.vue"])
        <x-inertia::head>
            <title>{{ config('app.name', 'Darkroom') }}</title>
        </x-inertia::head>
    </head>
    <body class="font-sans">
        <x-inertia::app />
    </body>
</html>
