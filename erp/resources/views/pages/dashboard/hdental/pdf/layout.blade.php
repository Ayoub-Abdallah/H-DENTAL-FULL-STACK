<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<title>{{ $documentTitle }} {{ $documentNumber }}</title>
<style>
    @page { margin: 28px 34px 54px 34px; }
    * { box-sizing: border-box; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 9.6px; color: #10164a; line-height: 1.45; }
    .brand-bar { height: 5px; background: #0f5ffd; border-radius: 3px; margin-bottom: 14px; }
    table { border-collapse: collapse; width: 100%; }
    .header td { vertical-align: top; }
    .logo { width: 62px; height: 62px; }
    .company-name { font-size: 15px; font-weight: bold; color: #0a0e45; letter-spacing: .3px; }
    .company-activity { color: #4a5689; font-size: 9px; margin-top: 1px; }
    .company-lines { color: #4a5689; font-size: 8.6px; margin-top: 4px; }
    .doc-box { text-align: right; }
    .doc-title { font-size: 16px; white-space: nowrap; font-weight: bold; color: #0f5ffd; letter-spacing: 1px; }
    .doc-number { font-size: 11px; font-weight: bold; margin-top: 2px; }
    .doc-meta { color: #4a5689; margin-top: 4px; font-size: 9px; }
    .pill { display: inline-block; padding: 2px 8px; border-radius: 9px; font-size: 8.5px; font-weight: bold; background: #eaf2ff; color: #1c54ed; }
    .pill.green { background: #e3f9ef; color: #0e9f6e; }
    .pill.orange { background: #fff1e6; color: #f0600a; }
    .pill.red { background: #feecec; color: #dc2626; }
    .parties { margin-top: 16px; }
    .parties td { vertical-align: top; width: 50%; }
    .card { border: 1px solid #dfe7fa; border-radius: 8px; padding: 9px 11px; }
    .card-label { font-size: 8px; text-transform: uppercase; letter-spacing: .8px; color: #6d7a99; font-weight: bold; margin-bottom: 3px; }
    .card-title { font-size: 11.5px; font-weight: bold; color: #0a0e45; }
    .muted { color: #6d7a99; }
    .lines { margin-top: 16px; }
    .lines th { background: #0f5ffd; color: #fff; font-size: 8.5px; text-transform: uppercase; letter-spacing: .4px; padding: 6px 6px; text-align: left; }
    .lines th:first-child { border-top-left-radius: 6px; }
    .lines th:last-child { border-top-right-radius: 6px; }
    .lines td { padding: 6px 6px; border-bottom: 1px solid #e6ecfa; vertical-align: top; }
    .lines tr:nth-child(even) td { background: #f7f9ff; }
    .num { text-align: right; white-space: nowrap; }
    .center { text-align: center; }
    .totals { margin-top: 12px; }
    .totals td { vertical-align: top; }
    .totals-box { width: 255px; margin-left: auto; }
    .totals-box td { padding: 4px 8px; }
    .totals-box .grand td { background: #0f5ffd; color: #fff; font-weight: bold; font-size: 11.5px; padding: 7px 8px; }
    .words { margin-top: 10px; padding: 8px 10px; background: #f4f7ff; border-radius: 6px; font-size: 9px; }
    .notes { margin-top: 12px; font-size: 8.8px; color: #36406e; }
    .signatures { margin-top: 26px; }
    .signatures td { width: 50%; vertical-align: top; padding-right: 10px; }
    .sign-box { border: 1px dashed #9fb4e6; border-radius: 8px; height: 82px; padding: 7px 9px; }
    .sign-label { font-size: 8.5px; font-weight: bold; color: #36406e; }
    .legal-ids { width: auto; margin-top: 4px; font-size: 8.2px; color: #36406e; }
    .legal-ids td { padding: 0 12px 1px 0; white-space: nowrap; }
    .legal-ids span { display: inline-block; min-width: 22px; font-weight: bold; color: #0a0e45; }
    .footer { position: fixed; bottom: -34px; left: 0; right: 0; text-align: center; font-size: 7.6px; color: #6d7a99; border-top: 1px solid #e3e9f8; padding-top: 5px; }
</style>
</head>
<body>
    <div class="footer">
        {{ $company['name'] }}
        @if( $company['nif'] ) · NIF : {{ $company['nif'] }} @endif
        @if( ! empty( $company['agrement'] ) ) · Agrément : {{ $company['agrement'] }} @endif
        @if( $company['rib'] || ! empty( $company['ccp'] ) ) <br>@if( $company['rib'] ){{ $company['bank'] ? $company['bank'] . ' — ' : '' }}RIB : {{ $company['rib'] }}@endif @if( ! empty( $company['ccp'] ) ){{ $company['rib'] ? ' · ' : '' }}CCP : {{ $company['ccp'] }}@endif @endif
        @if( $company['footer'] ) <br>{{ $company['footer'] }} @endif
    </div>

    <div class="brand-bar"></div>
    <table class="header">
        <tr>
            <td style="width: 70px;">
                @if( $logo )<img src="{{ $logo }}" class="logo" alt="">@endif
            </td>
            <td>
                <div class="company-name">{{ $company['name'] }}</div>
                <div class="company-activity">{{ $company['activity'] }}</div>
                @if( ! empty( $company['legal_form'] ) || ! empty( $company['capital'] ) )
                    <div class="company-lines">{{ $company['legal_form'] ?? '' }}@if( ! empty( $company['capital'] ) ){{ ! empty( $company['legal_form'] ) ? ' au capital de ' : 'Capital social : ' }}{{ $company['capital'] }}@endif</div>
                @endif
                <div class="company-lines">
                    @if( $company['address'] ){{ $company['address'] }}@if( $company['city'] ), {{ $company['city'] }}@endif<br>@endif
                    @if( $company['phone'] )Tél : {{ $company['phone'] }}@if( $company['phone2'] ) / {{ $company['phone2'] }}@endif @endif
                    @if( $company['email'] ) · {{ $company['email'] }}@endif
                    @if( $company['website'] ) · {{ $company['website'] }}@endif
                </div>
                <table class="legal-ids">
                    <tr>
                        <td><span>RC</span> {{ $company['rc'] ?: '—' }}</td>
                        <td><span>NIF</span> {{ $company['nif'] ?: '—' }}</td>
                    </tr>
                    <tr>
                        <td><span>NIS</span> {{ $company['nis'] ?: '—' }}</td>
                        <td><span>AI</span> {{ $company['ai'] ?: '—' }}</td>
                    </tr>
                </table>
            </td>
            <td class="doc-box" style="width: 240px;">
                <div class="doc-title">{{ $documentTitle }}</div>
                <div class="doc-number">N° {{ $documentNumber }}</div>
                <div class="doc-meta">
                    @foreach( ( $documentMeta ?? [] ) as $label => $value )
                        {{ $label }} : <strong>{{ $value }}</strong><br>
                    @endforeach
                </div>
                @isset( $documentStatus )
                    <div style="margin-top: 4px;"><span class="pill {{ $documentStatus['color'] ?? '' }}">{{ $documentStatus['label'] }}</span></div>
                @endisset
            </td>
        </tr>
    </table>

    @yield( 'content' )
</body>
</html>
