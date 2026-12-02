<?php

return [
    'max_months' => 120,
    // Case-insensitive substrings, intentionally conservative; this is not bot authentication.
    'excluded_user_agents' => ['bot', 'crawler', 'spider', 'slurp', 'zalo', 'facebookexternalhit', 'facebot', 'meta-external', 'preview', 'whatsapp', 'telegrambot', 'discordbot', 'slackbot', 'skypeuripreview', 'linkedinbot', 'pinterest', 'bingpreview', 'headless'],
];
