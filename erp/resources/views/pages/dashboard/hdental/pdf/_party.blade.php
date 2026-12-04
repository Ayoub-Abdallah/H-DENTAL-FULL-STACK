<div class="card">
    <div class="card-label">{{ $label }}</div>
    <div class="card-title">{{ $party['name'] ?? '—' }}</div>
    @if( ! empty( $party['company_name'] ) )<div>{{ $party['company_name'] }}</div>@endif
    @if( ! empty( $party['address'] ) )<div class="muted">{{ $party['address'] }}@if( ! empty( $party['city'] ) && ! str_contains( $party['address'], $party['city'] ) ), {{ $party['city'] }}@endif</div>@endif
    @if( ! empty( $party['phone'] ) )<div class="muted">Tél : {{ $party['phone'] }}</div>@endif
    @if( ! empty( $party['email'] ) )<div class="muted">{{ $party['email'] }}</div>@endif
    @php
        $legal = collect( [ 'RC' => $party['rc'] ?? null, 'NIF' => $party['nif'] ?? null, 'NIS' => $party['nis'] ?? null, 'AI' => $party['ai'] ?? null ] )->filter();
    @endphp
    @if( $legal->isNotEmpty() )
        <div class="muted" style="margin-top: 3px; font-size: 8.4px;">
            @foreach( $legal as $k => $v ){{ $k }} : {{ $v }}@if( ! $loop->last ) · @endif @endforeach
        </div>
    @endif
</div>
