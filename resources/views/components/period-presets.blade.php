@props(['active' => null, 'options' => [
    'month' => 'Bulan ini',
    'last-month' => 'Bulan lalu',
    'year' => 'Tahun ini',
]])

{{-- Quick period buttons; the one matching the current date range is blue. --}}
<div {{ $attributes->merge(['class' => 'flex flex-wrap items-center gap-2']) }} role="group" aria-label="Periode cepat">
    @foreach ($options as $key => $label)
        @php($on = $active === $key)
        <button type="button" wire:click="preset('{{ $key }}')" aria-pressed="{{ $on ? 'true' : 'false' }}"
                @class([
                    'rounded-lg px-3 py-1.5 text-xs font-semibold ring-1 transition',
                    'bg-brand-600 text-white ring-brand-600 shadow-sm' => $on,
                    'bg-white text-slate-600 ring-slate-200 hover:bg-slate-50' => ! $on,
                ])>
            {{ $label }}
        </button>
    @endforeach
</div>
