<?php

return [
    // Costs / reports dashboard
    'cost_by_machine' => 'Maintenance cost by machine',
    // "(no tax)": internal metrics (parts by their cost loaded on the work
    // order, mirror column work_orders.parts_cost), not billing. The parts
    // tax (2026-09-01) only applies in the cost report
    // (CostReportBuilder::totals()), never here — so nobody compares these
    // two figures against the report total as if they were the same thing.
    'total_fleet_cost' => 'Total fleet maintenance cost (no tax)',
    'service_count' => 'Services',
    'maintenance_cost' => 'Maintenance cost (no tax)',

    // Fleet movement
    'move_machine' => 'Move',
    'move_machines' => 'Move to jobsite',
    'move_to' => 'Destination',
    'move_confirm' => 'This changes the machine\'s current location. It will be recorded in the audit log.',
    'move_success' => 'Location updated.',
    'move_success_bulk' => 'Locations updated.',

    // Audit log
    'audit_log' => 'Audit log',
    'audit_logs' => 'Audit log',
    'date' => 'Date',
    'date_from' => 'From',
    'date_until' => 'Until',
    'causer' => 'User',
    'event' => 'Event',
    'description' => 'Description',
    'subject_type' => 'Record type',
    // Audit log record types. The key is the model class name in snake_case;
    // a missing key falls back to the class name.
    'subject_machine' => 'Machine',
    'subject_work_order' => 'Work order',
    'subject_role' => 'Role',
    'subject_horometer_reading' => 'Meter reading',
    'subject_id' => 'Record #',
    'changes' => 'Changes',
    'properties' => 'Details',
    'attribute' => 'Field',
    'old_value' => 'Old value',
    'new_value' => 'New value',
    'no_causer' => 'System',
    'event_created' => 'Created',
    'event_updated' => 'Updated',
    'event_deleted' => 'Deleted',
    'event_approved' => 'Approved',
    'event_imported' => 'Imported',
    'event_hourmeter_replaced' => 'Meter replacement',
    'event_location_moved' => 'Machine moved',
    'event_location_confirmed' => 'Location confirmed',

    // Quotes
    'quotes' => 'Quotes',
    'quote' => 'Quote',
    'title' => 'Title',
    'vendor' => 'Vendor',
    'amount' => 'Amount',
    'machine' => 'Machine',
    'work_order' => 'Work order',
    'file' => 'File',
    'expires_at' => 'Expires at',
    'share_link' => 'Share link',
    'copy_link' => 'Copy link',
    'link_copied' => 'Link copied to clipboard.',
    'public_expired' => 'This link has expired.',
    'public_view_file' => 'View / download file',
    'public_no_file' => 'No file attached to this quote.',
    'public_amount' => 'Amount',
    'public_vendor' => 'Vendor',
    'public_expires_at' => 'Valid until',

    // Reports / exports
    'export_pdf' => 'Export PDF',
    'export_excel' => 'Export Excel',
    'fleet_report_title' => 'Fleet Status Report',
    'generated_at' => 'Generated at',

    // PM Service Report importer
    'import_pm_report' => 'Import PM Service Report',
    'import_pm_report_modal_heading' => 'Import PM Service Report',
    'import_pm_report_modal_description' => 'Upload the PM Service Report Excel to update hours and readings for machines that already exist in the system. Machines in the report that don\'t match an existing one are NOT created: they are listed as "unmatched" for manual review.',
    'import_pm_report_submit' => 'Import',
    'import_pm_report_file_label' => 'Excel file (.xlsx)',
    'import_pm_report_file_help' => '"PM Service Report" format (Sheet1, 2 rows per machine).',
    'import_pm_report_notif_title' => 'PM Service Report import',
    'import_pm_report_summary' => ':updated updated · :unmatched unmatched · :warnings warnings',
    'import_pm_report_unmatched_list' => 'Unmatched: :ids',
    'import_pm_report_log' => 'PM Service Report import: :updated updated, :unmatched unmatched',

    // Hourmeter replacement
    'hourmeter_replaced_log' => 'Hour meter replaced on :machine: :old h (old) -> :new h (new)',

    // Fleet map
    'fleet_map' => 'Fleet map',
    'coords_approx_notice' => 'Coordinates shown are approximate (South Florida area) and pending client confirmation.',
    'no_coords' => 'No jobsites with coordinates yet.',
    'event_discarded' => 'Discarded',
    'machine_moved_log' => 'Machine moved to another job site',
    'location_confirmed_log' => 'Machine location confirmed with no changes',
    'machine_approved_log' => 'Data verified and approved',
    'machine_discarded_log' => 'Machine :machine discarded: set to inactive and removed from review',

    // An administrator handed someone a new password. The password itself is
    // NOT written to the log: what is kept is the fact and who did it.
    'event_password_generated' => 'Password regenerated',
    'event_role_deleted' => 'Role deleted',
    'user_password_generated_log' => 'A new password was generated for :user',
    'role_deleted_log' => 'Role :role was deleted and :count user(s) were moved',

    'import_duplicate_row' => ':machine appears more than once in the report: the :kept_hours :unit reading of :kept_date is used and the :dropped_hours :unit reading of :dropped_date is dropped. Review the file with the client.',
    'import_incoherent_reading' => ':machine: the :hours :unit reading of :date contradicts the history (:reason). The reading was NOT loaded; the rest of the row was.',
    'import_stale_reading' => ':machine: the report brings :report_hours :unit from :report_date, older than the :kept_hours :unit the machine already had. The :kept_hours :unit are kept and remaining hours are recomputed from the report anchor.',

    /*
     * Importer warnings. These were hardcoded in Spanish inside
     * PmServiceReportImporter, so an English user got them in Spanish while the
     * rest of the UI was translated. They now render in the language of
     * whoever runs the import.
     */
    'import_warn_no_reading' => ':machine (row :row): matched, but the report has no readable reading for this row; nothing was updated.',
    'import_warn_update_failed' => ':machine (row :row): update failed — :error',
    'import_warn_no_id' => 'Row :row: could not identify a machine ID in ":text"; skipped.',
    'import_warn_unreadable_last_service' => ':machine (row :row): last service unreadable (":raw"); the current value is kept.',
    'import_warn_unreadable_latest_reading' => ':machine (row :row): latest reading unreadable (":raw"); the current value is kept.',
    'import_warn_unreadable_remaining' => ':machine (row :row): remaining hours unreadable (":raw"); the current value is kept.',
    'import_warn_orphan_description' => 'Row :row: machine ":machine" has no data row (end of file); skipped.',

    // Trash (Batch A)
    'event_trashed' => 'Sent to trash',
    'event_restored' => 'Restored',
    'event_force_deleted' => 'Permanently deleted',
    'trash_log_trashed' => 'Sent to trash: :label',
    'trash_log_restored' => 'Restored from trash: :label',
    'trash_log_force_deleted' => 'Permanently deleted: :label',
    'trash_restored_ok' => ':label was restored.',
    'trash_restored_bulk_ok' => ':count record(s) were restored.',
    'trash_force_deleted_ok' => ':label was permanently deleted. This cannot be undone.',
    'trash_force_deleted_bulk_ok' => ':count record(s) were permanently deleted. This cannot be undone.',

    // Trash — impact of a permanent delete (finding E6-05 reopened by the
    // trash feature): logged BEFORE deleting, because afterwards the
    // dependents are gone and can't be counted anymore.
    'event_force_delete_impact' => 'Permanent delete impact',
    'trash_log_force_delete_impact' => 'Permanent delete of :label — took down :work_orders work order(s), :readings hour meter reading(s), :parts part(s), :alerts alert(s) and :field_reports field report(s).',
    'trash_force_delete_confirm_label' => 'Type ":value" to confirm',
    'trash_force_delete_confirm_help' => 'This delete removes history that cannot be recovered. Retype the exact code to enable the delete.',
    'trash_force_delete_confirm_mismatch' => "The text doesn't match. Nothing was deleted.",
    'trash_force_delete_bulk_confirm_label' => 'Type :count to confirm',
    'trash_force_delete_bulk_confirm_help' => 'Type the number of selected records to enable permanently deleting all of them.',

    // Meter replacement with unit (already stored keys do not change)
    'odometer_replaced_log' => 'Odometer replaced on :machine: :old mi (old) -> :new mi (new)',
    'meter_replaced_hours_to_miles_log' => 'Meter replaced on :machine, now in miles: :old h (old, in hours) -> :new mi (new)',
    'meter_replaced_miles_to_hours_log' => 'Meter replaced on :machine, now in hours: :old mi (old, in miles) -> :new h (new)',

    // PM import: the unit of the cell must be the machine unit
    'import_unit_name_hours' => 'hours',
    'import_unit_name_miles' => 'miles',
    'import_unit_mismatch' => ':machine (row :row): the report brings ":raw" in :found, but this machine is measured in :expected. The row was NOT loaded: units are never converted. If the machine unit is wrong, fix it on its page and import again.',
];
