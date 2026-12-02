<?php

return [
    'max_months' => 120,
    // Case-insensitive substrings, intentionally conservative; this is not bot authentication.
    'excluded_user_agents' => ['bot', 'crawler', 'spider', 'slurp', 'googleother', 'google-inspectiontool', 'mediapartners-google', 'facebookexternalhit', 'facebot', 'meta-external', 'preview', 'telegrambot', 'discordbot', 'slackbot', 'skypeuripreview', 'linkedinbot', 'pinterest', 'bingpreview', 'headless'],
    // Do not reject a normal browser just because its extensions mention an app brand.
    'excluded_exact_user_agents' => ['zalo', 'whatsapp'],
    'excluded_user_agent_prefixes' => ['zalo/', 'whatsapp/'],
];
