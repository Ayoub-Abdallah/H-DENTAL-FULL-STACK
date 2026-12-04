<?php
use App\Classes\Hook;
?>
<div class="hd-page-frame">
    @include( Hook::filter( 'ns-dashboard-header-file', '../common/dashboard-header' ) )
    <div id="dashboard-content" class="hd-page">
        @include( 'common.dashboard.title' )
        @yield( 'layout.dashboard.body.with-title' )
        @yield( 'layout.dashboard.with-title' )
    </div>
</div>