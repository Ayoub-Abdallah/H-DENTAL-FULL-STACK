@extends( 'layout.dashboard' )

@section( 'layout.dashboard.with-header' )
    @php
        $hdPageProps = $props ?? [];
    @endphp
    <{{ $component }} :props='@json( $hdPageProps )'></{{ $component }}>
@endsection
