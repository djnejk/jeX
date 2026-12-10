<?php
declare(strict_types=1);
use App\Core\Database;

return static function(Database $db):void {
    // Destructive dev reset: only known legacy module tables, children first.
    // Authentication tables and migration history remain intact. No FK bypass.
    $tables=[
        'activity_logs','api_tokens','application_settings','billing_item_allocations',
        'calendar_events','calendar_feeds','client_invitations','client_requests',
        'client_users','comments','cron_execution_logs','inbox_items',
        'invoice_correction_items','invoice_number_sequences','invoice_payments','invoice_refunds',
        'note_tags','notification_delivery_attempts','notification_events',
        'notification_preferences','operational_alerts','project_backlog_items',
        'project_costs','project_permissions','project_tags','recurring_occurrences',
        'recurring_pauses','sharing_tokens','task_checklist_items','task_reminder_jobs',
        'task_tags','billing_items','invoice_corrections','invoice_items','notes',
        'notification_jobs','recurring_services','tags','task_reminders','invoices',
        'note_categories','tasks','projects','clients','subjects','study_periods',
    ];
    foreach($tables as$table)$db->run('DROP TABLE IF EXISTS `'.$table.'`');
};
