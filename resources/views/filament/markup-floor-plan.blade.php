<x-filament-panels::page>
    @vite('resources/js/plan-editor.js')
    <div wire:ignore>
        <div data-plan-editor data-config="{{ json_encode($editor) }}"></div>
    </div>
</x-filament-panels::page>
