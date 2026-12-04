<?php
use App\Classes\Hook;
?>
<div class="hd-page-frame">
    @include( Hook::filter( 'ns-dashboard-header-file', '../common/dashboard-header' ) )
    <div id="dashboard-content" class="hd-page">
        @yield( 'layout.dashboard.body.with-header' )
        @yield( 'layout.dashboard.with-header' )
    </div>
</div>