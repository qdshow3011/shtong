<?php

return [
    // Seconds allowed for one upstream subscription request (including redirects).
    'timeout' => (int) env('UPSTREAM_SUBSCRIPTION_TIMEOUT', 10),

    // Hard limits for fetched subscription bodies and parsed nodes.
    'max_bytes' => (int) env('UPSTREAM_SUBSCRIPTION_MAX_BYTES', 2 * 1024 * 1024),
    'max_nodes' => (int) env('UPSTREAM_SUBSCRIPTION_MAX_NODES', 500),
    'max_redirects' => (int) env('UPSTREAM_SUBSCRIPTION_MAX_REDIRECTS', 5),

    // SSRF guard. Keep this disabled in production; it exists only for local tests.
    'allow_private_hosts' => (bool) env('UPSTREAM_SUBSCRIPTION_ALLOW_PRIVATE_HOSTS', false),

    'user_agent' => env('UPSTREAM_SUBSCRIPTION_USER_AGENT', 'shtong-upstream-importer/1.0 clash.meta'),
];
