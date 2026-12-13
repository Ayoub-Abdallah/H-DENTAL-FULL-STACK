<div class="card">
    <div class="card-label">{{ $label }}</div>
    <div class="card-title">{{ $party['name'] ?? '—' }}</div>
    @if( ! empty( $party['company_name'] ) )<div>{{ $party['company_name'] }}</div>@endif
    @if( ! empty( $party['address'] ) )<div class="muted">{{ $party['address'] }}@if( ! empty( $party['city'] ) && ! str_contains( $party['address'], $party['city'] ) ), {{ $party['city'] }}@endif</div>@endif
    @if( ! empty( $party['phone'] ) )<div class="muted">Tél : {{ $party['phone'] }}</div>@endif
    @if( ! empty( $party['email'] ) )<div class="muted">{{ $party['email'] }}</div>@endif
    @php
        $legal = collect( [ 'RC' => $party['rc'] ?? null, 'NIF' => $party['nif'] ?? null, 'NIS' => $party['nis'] ?? null, 'AI' => $party['ai'] ?? null ] );
        $showLegal = ( $legalIds ?? false ) || $legal->filter()->isNotEmpty();
    @endphp
    @if( $showLegal )
        <table class="legal-ids" style="margin-top: 4px;">
            <tr><td><span>RC</span> {{ $legal['RC'] ?: '—' }}</td><td><span>NIF</span> {{ $legal['NIF'] ?: '—' }}</td></tr>
            <tr><td><span>NIS</span> {{ $legal['NIS'] ?: '—' }}</td><td><span>AI</span> {{ $legal['AI'] ?: '—' }}</td></tr>
        </table>
    @endif
</div>
