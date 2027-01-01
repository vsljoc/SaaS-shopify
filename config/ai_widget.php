<?php

return [
    'enabled' => env('AI_WIDGET_ENABLED', true),
    // The most a customer can set for all chatbots of a workspace, in AI credits. High enough for the largest plan
    // (2,000 a month) and credits bought on top; what a chatbot really spends is limited in its own settings.
    'workspace_daily_credits' => 1000,
    'workspace_monthly_credits' => 10000,
    'request_credits' => 5,
    'concurrent_requests' => 2,
    'session_questions' => 20,
    'session_minutes' => 60,
    // Saved website chats are deleted this many days after their last message.
    'chat_retention_days' => (int) env('AI_CHAT_RETENTION_DAYS', 180),
];
