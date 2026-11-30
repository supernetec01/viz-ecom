<?php

return [
    'production_delete_enabled' => env('MAINTENANCE_PRODUCTION_DELETE_ENABLED', false),
    'retention_scheduled' => env('RETENTION_SCHEDULED', false),
    'audit_scheduled' => env('AUDIT_RETENTION_SCHEDULED', false),
    'production_batch_limit' => (int) env('MAINTENANCE_PRODUCTION_BATCH_LIMIT', 50),
    'batch_limit' => (int) env('MAINTENANCE_BATCH_LIMIT', 200),
    'audit_months' => (int) env('AUDIT_RETENTION_MONTHS', 12),
];
