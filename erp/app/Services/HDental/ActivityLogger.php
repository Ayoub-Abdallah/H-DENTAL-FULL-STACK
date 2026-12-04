<?php

namespace App\Services\HDental;

use App\Models\HDental\ActivityLog;
use Illuminate\Support\Facades\Auth;
use Throwable;

/**
 * Historique des opérations: every business action is recorded with
 * its author, module and subject so it can be audited later.
 */
class ActivityLogger
{
    /**
     * @param array<string, mixed> $properties
     */
    public function log( string $action, string $module, string $description, ?object $subject = null, ?string $label = null, array $properties = [] ): ?ActivityLog
    {
        try {
            $log = new ActivityLog;
            $log->user_id = Auth::id();
            $log->action = $action;
            $log->module = $module;
            $log->subject_type = $subject ? get_class( $subject ) : null;
            $log->subject_id = $subject->id ?? null;
            $log->subject_label = $label ?? ( $subject->code ?? $subject->number ?? $subject->name ?? null );
            $log->description = $description;
            $log->properties = empty( $properties ) ? null : $properties;
            $log->ip_address = request()?->ip();
            $log->created_at = now();
            $log->save();

            return $log;
        } catch ( Throwable $exception ) {
            report( $exception );

            return null;
        }
    }
}
