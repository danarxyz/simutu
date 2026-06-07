<?php

return [
    'device' => [
        'heartbeat_ttl' => 90,
    ],
    'failure_rate' => [
        'warn'   => 5,
        'danger' => 10,
    ],
    'heartbeat_stale_minutes' => 720,
    'breaker' => [
        'failure_threshold' => 3,
    ],
    'stuck_after_minutes'         => 15,
    'release_per_minute'          => 6,
    'problem_recipient_threshold' => 3,
];
