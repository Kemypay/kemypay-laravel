<?php

/*
|--------------------------------------------------------------------------
| KemyPay
|--------------------------------------------------------------------------
|
| Accept crypto payments worldwide and mobile money. Get your keys in
| Developers → API keys of your KemyPay space, and keep them in your .env:
|
|     KEMYPAY_SECRET_KEY=sk_test_...        (server only)
|     KEMYPAY_PUBLISHABLE_KEY=pk_test_...   (web pages, with kemypay.js)
|     KEMYPAY_WEBHOOK_SECRET=...            (Developers → Webhooks)
|
| Docs: https://docs.kemypay.com
|
*/

return [

    /*
    | Secret key (sk_test_… or sk_live_…). Server side only: never put it in a
    | view, a JavaScript file or a mobile app. It works only from the allowed
    | IP addresses of your servers.
    */
    'secret_key' => env('KEMYPAY_SECRET_KEY'),

    /*
    | Publishable key (pk_test_… or pk_live_…), used by kemypay.js in the
    | browser through the @kemypayJs Blade directive. A secret key here is
    | refused with an error, so it can never reach a page by mistake.
    */
    'publishable_key' => env('KEMYPAY_PUBLISHABLE_KEY'),

    /*
    | API client. The defaults fit almost every application.
    |
    | max_retries: reads (GET) are retried after a network error, a 5xx answer
    | or a 429, waiting 0.5 s, 1 s, 2 s… up to max_retry_delay seconds. Writes
    | (POST) are never retried automatically: send the same `reference`
    | (sessions, mobile money) or `order_id` (crypto) to retry them safely.
    */
    'api_base' => env('KEMYPAY_API_BASE', 'https://api.kemypay.com/v1'),
    'timeout' => (float) env('KEMYPAY_TIMEOUT', 30),
    'connect_timeout' => (float) env('KEMYPAY_CONNECT_TIMEOUT', 10),
    'max_retries' => (int) env('KEMYPAY_MAX_RETRIES', 2),
    'max_retry_delay' => (float) env('KEMYPAY_MAX_RETRY_DELAY', 8),

    'webhook' => [

        /*
        | Signing secret of your webhook endpoint (Developers → Webhooks). It
        | verifies the payment_session.*, crypto.payment.* and
        | mobile_money.collection.* events sent to your account endpoint.
        */
        'secret' => env('KEMYPAY_WEBHOOK_SECRET'),

        /*
        | More secrets accepted on the same route, for example the
        | webhook_secret of a mobile money service whose webhook_url points to
        | this route, or the old secret during a rotation. Comma separated.
        */
        'additional_secrets' => array_values(array_filter(array_map('trim', explode(',', (string) env('KEMYPAY_WEBHOOK_ADDITIONAL_SECRETS', ''))))),

        /*
        | Deliveries older (or newer) than this many seconds are refused, to
        | block replayed requests. 300 = 5 minutes.
        */
        'tolerance' => (int) env('KEMYPAY_WEBHOOK_TOLERANCE', 300),

        /*
        | The webhook route: POST https://your-app.example/{path}. It is
        | outside the "web" middleware group (no session, no CSRF token).
        | Set `enabled` to false to declare your own route with the
        | `kemypay.webhook` middleware.
        */
        'enabled' => (bool) env('KEMYPAY_WEBHOOK_ROUTE', true),
        'path' => env('KEMYPAY_WEBHOOK_PATH', 'kemypay/webhook'),
        'middleware' => [],

        /*
        | The same event (same `id`) can be delivered more than once. When
        | `deduplicate` is on, an event already handled is answered 200 without
        | dispatching it again. Uses the cache: pick a shared store (redis,
        | database…) when you run several servers.
        */
        'deduplicate' => (bool) env('KEMYPAY_WEBHOOK_DEDUPLICATE', true),
        'cache_store' => env('KEMYPAY_WEBHOOK_CACHE_STORE'),
        'deduplicate_ttl' => (int) env('KEMYPAY_WEBHOOK_DEDUPLICATE_TTL', 172800),
    ],

    'js' => [

        /*
        | kemypay.js, loaded by @kemypayJs. Pin the version in production.
        | Set `integrity` to the SRI hash of that exact file if you use one.
        */
        'url' => env('KEMYPAY_JS_URL', 'https://unpkg.com/kemypay@0.1.1/dist/kemypay.min.js'),
        'integrity' => env('KEMYPAY_JS_INTEGRITY'),
    ],

];
