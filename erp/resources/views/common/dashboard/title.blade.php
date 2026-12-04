<?php

use App\Classes\Hook;
use App\Classes\Output;
use App\Events\AfterDashboardTitleEvent;
use App\Events\BeforeDashboardTitleEvent;

?>
<?php echo Output::dispatch( BeforeDashboardTitleEvent::class ); ?>

<div class="page-inner-header mb-6 flex items-start justify-between gap-4">
    <div class="min-w-0">
        <h3 class="hd-page-title text-[28px] leading-tight text-fontcolor font-bold">{!! $title ?? __( 'Unnamed Page' ) !!}</h3>
        <p class="hd-page-subtitle text-fontcolor-soft mt-1">{{ $description ?? __( 'No description' ) }}</p>
    </div>
    @if ( ! empty( $dashboardTitleActionTarget ) )
        <div id="{{ $dashboardTitleActionTarget }}" class="shrink-0"></div>
    @endif
</div>
@include( 'components.session-message' )

<?php echo Output::dispatch( AfterDashboardTitleEvent::class ); ?>
