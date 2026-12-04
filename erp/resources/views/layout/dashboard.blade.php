<?php
use App\Services\DateService;
use App\Services\MenuService;
use Illuminate\Support\Facades\Auth;

/**
 * @var MenuService $menus
 */
$menus  =   app()->make( MenuService::class );

/**
 * @var DateService $dateService
 */
$dateService  =   app()->make( DateService::class );

if ( Auth::check() ) {
    $theme  =   Auth::user()->attribute?->theme ?: ns()->option->get( 'ns_default_theme', 'hdental' );
} else {
    $theme  =   ns()->option->get( 'ns_default_theme', 'hdental' );
}

if ( ! array_key_exists( $theme, config( 'nexopos.themes' ) ) ) {
    $theme  =   'hdental';
}

$storeName  =   ns()->option->get( 'ns_store_name', 'H Dental Products' );
$hdShell    =   $shell ?? 'default';
$hdLogo     =   app( \App\Services\HDental\CompanyService::class )->appLogo();
$hdNameParts    =   preg_split( '/\s+/', trim( $storeName ) );
$hdNameLast     =   count( $hdNameParts ) > 1 ? array_pop( $hdNameParts ) : '';
$hdNameFirst    =   implode( ' ', $hdNameParts );
?>
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" data-theme="{{ $theme }}" data-shell="{{ $hdShell }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ App\Services\Helper::pageTitle( $title ?? __( 'Unnamed Page' ) ) }}</title>
    <link rel="icon" type="image/png" href="{{ $hdLogo }}">
    <script>
        /**
         * H Dental shell: sidebar state is applied before the first paint
         * so the layout never jumps. Desktop = expanded / collapsed rail,
         * below 1024px = off-canvas drawer.
         */
        ( function () {
            var root = document.documentElement;
            var key = root.dataset.shell === 'pos' ? 'hd.sidebar.pos' : 'hd.sidebar';
            var pref = null;
            try { pref = window.localStorage.getItem( key ); } catch ( e ) {}
            var collapsedByDefault = root.dataset.shell === 'pos' || window.innerWidth < 1280;
            if ( pref === 'collapsed' || ( pref === null && collapsedByDefault ) ) {
                root.classList.add( 'hd-sidebar-collapsed' );
            }
            window.hdShell = {
                isDrawer: function () { return window.innerWidth < 1024; },
                isCollapsed: function () { return ! this.isDrawer() && root.classList.contains( 'hd-sidebar-collapsed' ); },
                toggle: function () {
                    if ( this.isDrawer() ) {
                        root.classList.toggle( 'hd-sidebar-open' );
                        return;
                    }
                    var collapsed = root.classList.toggle( 'hd-sidebar-collapsed' );
                    try { window.localStorage.setItem( key, collapsed ? 'collapsed' : 'expanded' ); } catch ( e ) {}
                    window.dispatchEvent( new CustomEvent( 'hd:sidebar', { detail: { collapsed: collapsed } } ) );
                },
                close: function () { root.classList.remove( 'hd-sidebar-open' ); }
            };
            document.addEventListener( 'keydown', function ( event ) {
                if ( ( event.ctrlKey || event.metaKey ) && ( event.key || '' ).toLowerCase() === 'b' ) {
                    event.preventDefault();
                    window.hdShell.toggle();
                }
                if ( event.key === 'Escape' ) {
                    window.hdShell.close();
                }
            } );
            window.addEventListener( 'resize', function () {
                if ( ! window.hdShell.isDrawer() ) {
                    window.hdShell.close();
                }
            } );
        } )();
    </script>
    @include( 'layout._header-injection')
    @vite([
        'resources/scss/line-awesome/1.3.0/scss/line-awesome.scss',
        'resources/css/animations.css',
        'resources/css/fonts.css',
        'resources/css/' . $theme . '.css'
    ])
    @yield( 'layout.dashboard.header' )
    @include( 'layout._header-script' )
    @vite([ 'resources/ts/vue-runtime.ts' ])
    @vite([ 'resources/ts/lang-loader.ts' ])
</head>
<body class="hd-body" <?php echo in_array( app()->getLocale(), config( 'nexopos.rtl-languages' ) ) ? 'dir="rtl"' : "";?>>
    <div class="hd-shell">
        <div id="dashboard-aside" class="hd-aside-host">
            <aside class="hd-aside" aria-label="{{ __( 'Navigation principale' ) }}">
                <div class="hd-aside-head">
                    <a href="{{ ns()->url( '/dashboard' ) }}" class="hd-brand" title="{{ $storeName }}">
                        <img src="{{ $hdLogo }}" class="hd-brand-logo" alt="{{ $storeName }}"/>
                        <span class="hd-brand-text">
                            <span>{{ $hdNameFirst }}</span>
                            @if ( $hdNameLast )<span>{{ $hdNameLast }}</span>@endif
                        </span>
                    </a>
                    <button type="button" class="hd-aside-close" @click="closeSidebar()" aria-label="{{ __( 'Fermer le menu' ) }}">
                        <i class="las la-times"></i>
                    </button>
                </div>
                <nav class="hd-aside-nav">
                    <ul id="aside-menu" v-cloak>
                        @foreach( $menus->getMenus() as $identifier => $menu )
                            <ns-menu identifier="{{ $identifier }}" toggled="{{ $menu[ 'toggled' ] ?? '' }}" label="{{ @$menu[ 'label' ] }}" icon="{{ @$menu[ 'icon' ] }}" href="{{ @$menu[ 'href' ] }}" notification="{{ $menu[ 'notification' ] ?? ( $menu[ 'counter' ] ?? 0 ) }}" id="menu-{{ $identifier }}">
                                @if ( isset( $menu[ 'childrens' ] ) )
                                    @foreach( $menu[ 'childrens' ] as $subIdentifier => $submenu )
                                    <ns-submenu :active="{{ ( isset( $submenu[ 'active' ] ) ? ( $submenu[ 'active' ] ? 'true' : 'false' ) : 'false' ) }}" href="{{ $submenu[ 'href' ] }}" id="submenu-{{ $subIdentifier }}">{{ $submenu[ 'label' ] }}</ns-submenu>
                                    @endforeach
                                @endif
                            </ns-menu>
                        @endforeach
                    </ul>
                </nav>
                <div class="hd-aside-foot">
                    <div class="hd-aside-status">
                        <span class="hd-online-pill" title="{{ __( 'Connecté au serveur' ) }}">
                            <span class="hd-online-dot"></span>
                            <span class="hd-online-label">{{ __( 'En ligne' ) }}</span>
                        </span>
                        <button type="button" class="hd-collapse-button" @click="toggleSidebar()" aria-label="{{ __( 'Réduire ou agrandir le menu (Ctrl+B)' ) }}" title="{{ __( 'Réduire / agrandir (Ctrl+B)' ) }}">
                            <i class="las la-angle-double-left"></i>
                        </button>
                    </div>
                </div>
            </aside>
        </div>
        <div class="hd-drawer-overlay" onclick="window.hdShell && window.hdShell.close()" aria-hidden="true"></div>
        @hasSection( 'layout.dashboard.canvas' )
            @yield( 'layout.dashboard.canvas' )
        @else
        <div id="dashboard-body" class="hd-main">
            <div class="hd-main-scroll hd-scroll">
                @hasSection( 'layout.dashboard.body' )
                    @yield( 'layout.dashboard.body' )
                @endif

                @hasSection( 'layout.dashboard.body.with-header' )
                    @include( 'common.dashboard.with-header' )
                @endif

                @hasSection( 'layout.dashboard.with-header' )
                    @include( 'common.dashboard.with-header' )
                @endif

                @hasSection( 'layout.dashboard.body.with-title' )
                    @include( 'common.dashboard.with-title' )
                @endif

                @hasSection( 'layout.dashboard.with-title' )
                    @include( 'common.dashboard.with-title' )
                @endif

                @if ( $hdShell !== 'pos' )
                <footer class="hd-footer">
                    <span>© {{ date( 'Y' ) }} {{ $storeName }} — {{ __( 'Gestion commerciale, point de vente & stock' ) }}</span>
                    <span>{{ __( 'Réalisé par ORIZON' ) }}</span>
                </footer>
                @endif
            </div>
        </div>
        @endif
    </div>
    @section( 'layout.dashboard.footer' )
        @include( 'common.popups' )
        @include( 'common.dashboard-footer' )
    @show
</body>
</html>
