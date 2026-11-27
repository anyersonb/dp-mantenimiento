<?php

return [
    'alerts' => 'Alerts',
    'alert' => 'Alert',
    'type' => 'Type',
    'title' => 'Title',
    'message' => 'Message',
    'status' => 'Status',
    'notified_at' => 'Notified at',
    'created_at' => 'Created',
    'acknowledge' => 'Acknowledge',
    'resolve' => 'Resolve',
    'empty_heading' => 'No alerts',
    'empty_desc' => 'Service, checklist and hour meter alerts will show up here.',

    'status_open' => 'Open',
    'status_acknowledged' => 'Acknowledged',
    'status_resolved' => 'Resolved',

    'type_service' => 'Service',
    'type_checklist' => 'Checklist',
    'type_hourmeter' => 'Hour meter',
    'type_other' => 'Other',

    'auto_title' => 'Service due soon: :machine',
    'auto_message' => 'Machine :machine has :hours h left to its next scheduled service.',
    'auto_message_miles' => 'Machine :machine has :hours mi left to its next scheduled service.',

    'checklist_title' => 'Checklist alert: :machine (:code)',

    'create_work_order' => 'Create work order',
    'create_work_order_confirm' => 'This will open a new preventive work order for this machine and mark the alert as acknowledged.',

    'mail_subject' => 'Fleet: :count machine(s) to review for service',
    'mail_subject_urgent' => 'Fleet: :urgent OUT OF TOLERANCE — :count machine(s) to review',
    'mail_heading' => 'Fleet service status',
    'mail_intro' => 'Today\'s snapshot (:date): :count machine(s) due or overdue for their scheduled service.',
    'mail_section_upcoming' => 'Coming up for maintenance',
    'mail_section_upcoming_help' => 'They still have hours (or miles) left, but are already inside their early warning.',
    'mail_section_overdue_tolerated' => 'Overdue, within tolerance',
    'mail_section_overdue_tolerated_help' => 'They are past their service, but still inside the tolerated margin.',
    'mail_section_overdue_urgent' => 'Out of tolerance — urgent',
    'mail_section_overdue_urgent_help' => 'Past their service beyond the tolerated margin. They need attention now.',
    'mail_col_machine' => 'Type / make / model',
    'mail_col_remaining' => 'Remaining',
    'mail_col_last_reading' => 'Last reading',
    'mail_cta' => 'Open the fleet dashboard',
];
