<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Deploy hook
    |--------------------------------------------------------------------------
    | GitHub Actions calls POST /hooks/deploy/{token} after a release has been
    | switched live. The token must match this value exactly.
    */
    'deploy_hook_token' => env('DEPLOY_HOOK_TOKEN'),

    /*
    |--------------------------------------------------------------------------
    | Release layout (Deployer)
    |--------------------------------------------------------------------------
    | On Hostinger the app lives in ~/crm/releases/<n> with ~/crm/current as a
    | symlink. Locally these paths do not exist and the rollback tools hide.
    */
    'deploy_path' => env('DEPLOY_PATH'),
    'version_file' => env('APP_VERSION_FILE', '.release'),

    /*
    |--------------------------------------------------------------------------
    | Defaults
    |--------------------------------------------------------------------------
    */
    'reporting_currency' => env('REPORTING_CURRENCY', 'GBP'),
    'default_currency' => env('DEFAULT_CURRENCY', 'GBP'),
    'default_timezone' => env('DEFAULT_TIMEZONE', 'Europe/London'),
    'reveal_limit_per_hour' => (int) env('REVEAL_LIMIT_PER_HOUR', 30),
    'invitation_expiry_days' => (int) env('INVITATION_EXPIRY_DAYS', 7),

    // Two-factor is forced for Super Admins and Admins (document rule). Set the
    // env key to false locally to sign in without an authenticator app.
    'require_two_factor' => (bool) env('LIQUIFY_REQUIRE_TWO_FACTOR', true),

    // Sign-in security (office network, phones, blocked addresses). Set the env key to false
    // when an Admin has locked everybody out, sign in, fix the rules, then remove the line.
    'sign_in_rules' => (bool) env('LIQUIFY_SIGN_IN_RULES', true),

    // Behind a tunnel or proxy (ngrok, Cloudflare) the visitor's https address
    // arrives in forwarded headers. Empty on Hostinger; "*" on a local machine
    // behind a tunnel; or a comma-separated list of proxy addresses.
    'trusted_proxies' => env('TRUSTED_PROXIES'),

    'currencies' => ['GBP', 'AUD', 'USD', 'EUR', 'CAD', 'NZD'],

    /*
    |--------------------------------------------------------------------------
    | Website leads
    |--------------------------------------------------------------------------
    | The signed entry point for liquify.php: a request older than the replay
    | window is refused, each website may send 120 requests a minute, and a
    | website with no lead for 48 hours turns amber.
    */
    'ingest' => [
        'replay_window' => (int) env('INGEST_REPLAY_WINDOW', 300),
        'rate_limit' => (int) env('INGEST_RATE_LIMIT', 120),
    ],

    /*
    |--------------------------------------------------------------------------
    | Meta (Facebook Lead Ads and Messenger)
    |--------------------------------------------------------------------------
    | One Meta app for every brand. The secret signs incoming webhooks; the
    | verify token is any long random text you also enter in the Meta app.
    | login_config_id is the optional "Facebook Login for Business"
    | configuration; without it the classic permission list is requested.
    */
    'meta' => [
        'app_id' => env('META_APP_ID'),
        'app_secret' => env('META_APP_SECRET'),
        'verify_token' => env('META_VERIFY_TOKEN'),
        'login_config_id' => env('META_LOGIN_CONFIG_ID'),
        'graph_version' => env('META_GRAPH_VERSION', 'v26.0'),
        'rate_limit' => (int) env('META_WEBHOOK_RATE_LIMIT', 120),
    ],

    /*
    |--------------------------------------------------------------------------
    | Instant chat signals (Ably)
    |--------------------------------------------------------------------------
    | Optional. The hosting cannot hold open connections, so a free Ably account does: the server sends it a
    | one-word signal ("changed") and the open chat boxes and Inboxes ask for the real thing at once. The key is
    | "appId.keyId:secret" from the Ably dashboard (an API key with Publish and Subscribe). Empty: no signals,
    | everything polls every few seconds as before. Only the privacy page's list of companies needs to know.
    */
    'realtime' => [
        'ably_key' => env('ABLY_API_KEY'),
        'ably_host' => env('ABLY_HOST', 'main.realtime.ably.net'),
        'ably_scheme' => env('ABLY_SCHEME', 'https'),
    ],

    /*
    |--------------------------------------------------------------------------
    | The assistant (free AI for the team)
    |--------------------------------------------------------------------------
    | Optional. With a free Groq key the team gets "Suggest a reply", "Fix my writing", "Translate my reply" and
    | "Summarise" in chats and on leads. Text goes out with names, email addresses and phone numbers replaced by
    | placeholders, and nothing is sent by itself: a person reads what comes back. Empty key: none of it is shown.
    | groq_models are tried in order (the next one when the first is at its free limit); daily_cap is the most
    | questions the whole CRM asks in a day. The privacy page names Groq while a key is set.
    */
    /*
    | Reach out (16 Dec 2026): hidden until calls reach LiquifyCRM (Dialpad or 8x8, user decision the same
    | day). Without them a lead the seller rang still looks untouched, so the list and the lead's warning
    | would be wrong. LIQUIFY_REACH_OUT=true switches both on again.
    */
    'reach_out' => (bool) env('LIQUIFY_REACH_OUT', false),

    'ai' => [
        'groq_key' => env('GROQ_API_KEY'),
        'groq_models' => env('GROQ_MODELS', 'openai/gpt-oss-120b,openai/gpt-oss-20b,qwen/qwen3.8-27b'),
        'groq_url' => env('GROQ_URL', 'https://api.groq.com/openai/v1'),
        'daily_cap' => (int) env('AI_DAILY_CAP', 800),
    ],

    /*
    |--------------------------------------------------------------------------
    | Live chat on the websites
    |--------------------------------------------------------------------------
    | How long a website chat keeps what visitors send (the privacy pages say so, change them with these):
    | files are deleted after file_days; the chat of a visitor who never gave an email address or a phone
    | number, with the visitor's details, after anonymous_days. A widget may allow files up to max_upload_mb
    | (its own setting, at most 25).
    */
    'chat' => [
        'file_days' => (int) env('CHAT_FILE_DAYS', 180),
        'anonymous_days' => (int) env('CHAT_ANONYMOUS_DAYS', 14),
        'page_view_days' => (int) env('CHAT_PAGE_VIEW_DAYS', 30),
        'max_upload_mb' => (int) env('CHAT_MAX_UPLOAD_MB', 10),
        // The relay for voice calls that cannot connect directly (docs/CALLS_PLAN.md): "host:port", a username and a
        // password from the relay's dashboard. Empty: calls still work where the two browsers reach each other.
        'turn' => [
            'url' => env('CHAT_TURN_URL'),
            'username' => env('CHAT_TURN_USERNAME'),
            'password' => env('CHAT_TURN_PASSWORD'),
        ],
    ],

    'sites' => [
        'quiet_hours' => (int) env('SITE_QUIET_HOURS', 48),
    ],

    /*
    |--------------------------------------------------------------------------
    | Public pages (privacy policy, delete your data)
    |--------------------------------------------------------------------------
    | Who runs this installation and where privacy requests go. Both are shown
    | on /privacy and /data-deletion, the two addresses the Meta app links to.
    | Change "updated" whenever the wording of either page changes.
    */
    'legal' => [
        'name' => env('LIQUIFY_LEGAL_NAME', 'LiquifyCRM'),
        'email' => env('LIQUIFY_LEGAL_EMAIL', 'rabeet0846551@gmail.com'),
        'facebook_app' => env('LIQUIFY_LEGAL_FACEBOOK_APP', 'LiquifyCRM Leads'),
        'updated' => '2026-12-16',
    ],

    /*
    |--------------------------------------------------------------------------
    | Brand palette (Liquify Orange)
    |--------------------------------------------------------------------------
    | Exact values from the design section of the architecture document.
    */
    'palette' => [
        'primary' => [
            50 => '#FFF4ED',
            100 => '#FFE6D5',
            200 => '#FFCDAA',
            300 => '#FFAE78',
            400 => '#FF8A4C',
            500 => '#FF6B2C',
            600 => '#F7631B',
            700 => '#E04E0B',
            800 => '#B8400A',
            900 => '#94360C',
            950 => '#4F1906',
        ],
    ],
];
