<?php

return [
    'enabled' => env('AI_WIDGET_ENABLED', true),
    // Finite platform ceilings, in AI credits, in addition to customer deployment caps.
    'workspace_daily_credits' => 100,
    'workspace_monthly_credits' => 1000,
    'request_credits' => 5,
    'concurrent_requests' => 2,
    'session_questions' => 20,
    'session_minutes' => 60,
    // Saved website chats are deleted this many days after their last message.
    'chat_retention_days' => (int) env('AI_CHAT_RETENTION_DAYS', 180),
];
