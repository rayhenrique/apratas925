@props([
    'trashed' => false,
    'active' => false,
    'featured' => false,
])

<div class="inline-flex flex-wrap items-center gap-1.5">
    @if ($trashed)
        <x-ui.badge variant="sold-out">Na lixeira</x-ui.badge>
    @elseif ($active)
        <x-ui.badge variant="available">Ativo</x-ui.badge>
        @if ($featured)
            <x-ui.badge variant="silver">Destaque</x-ui.badge>
        @endif
    @else
        <x-ui.badge variant="low-stock">Inativo</x-ui.badge>
    @endif
</div>
