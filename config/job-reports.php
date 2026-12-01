<?php

return [
    'hmac_key' => env('JOB_REPORT_HMAC_KEY', ''),
    'retention_scheduled' => env('REPORT_RETENTION_SCHEDULED', false),
];
