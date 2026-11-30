@props(['supplier'])

<address class="not-italic wrap-anywhere">
    @isset($supplier['trade_name'])
        <p>{{ $supplier['trade_name'] }}</p>
    @endisset
    @isset($supplier['owner'])
        <p>Proprietário: {{ $supplier['owner'] }}</p>
    @endisset
    @isset($supplier['cnpj'])
        <p>CNPJ {{ $supplier['cnpj'] }}</p>
    @endisset
    @if (($street = implode(', ', array_filter([$supplier['street'] ?? null, $supplier['number'] ?? null, $supplier['district'] ?? null], static fn ($value) => $value !== null))) !== '')
        <p>{{ $street }}</p>
    @endif
    @if ($locality = implode(' · ', array_filter([$supplier['city'] ?? null, $supplier['state'] ?? null, $supplier['postal_code'] ?? null, $supplier['country'] ?? null])))
        <p>{{ $locality }}</p>
    @endif
    @isset($supplier['email'])
        <a class="inline-flex min-h-[44px] items-center underline underline-offset-4" href="mailto:{{ str_replace('%40', '@', rawurlencode($supplier['email'])) }}">{{ $supplier['email'] }}</a>
    @endisset
</address>
