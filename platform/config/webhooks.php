<?php

return [
    // First attempt right after the response (where the server can finish it early). Off = cron only.
    'send_after_response' => env('WEBHOOKS_SEND_AFTER_RESPONSE', true),
];
