<?php

return [
    'rate_limit'         => (int) env('EXPORT_RATE_LIMIT', 5),
    'rate_decay_seconds' => (int) env('EXPORT_RATE_DECAY_SECONDS', 3600),
];
