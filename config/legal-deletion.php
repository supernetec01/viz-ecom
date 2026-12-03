<?php

return [
    'production_enabled' => env('LEGAL_DELETION_PRODUCTION_ENABLED', false),
    'daily_limit' => (int) env('LEGAL_DELETION_DAILY_LIMIT', 20),
];
