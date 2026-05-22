<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Chatwoot Instance URL
    |--------------------------------------------------------------------------
    | The base URL of your Chatwoot instance (without trailing slash).
    | Example: https://app.chatwoot.com
    */
    'url' => env('CHATWOOT_URL'),

    /*
    |--------------------------------------------------------------------------
    | API Tokens
    |--------------------------------------------------------------------------
    | bot_token   → used to send messages (outgoing)
    | agent_token → used to manage conversations, labels, assignments, etc.
    */
    'bot_token'   => env('CHATWOOT_BOT_TOKEN'),
    'agent_token' => env('CHATWOOT_AGENT_TOKEN'),

    /*
    |--------------------------------------------------------------------------
    | Account ID
    |--------------------------------------------------------------------------
    | The numeric ID of your Chatwoot account.
    */
    'account_id' => env('CHATWOOT_ACCOUNT_ID'),

    /*
    |--------------------------------------------------------------------------
    | Webhook Secret
    |--------------------------------------------------------------------------
    | A secret token appended as ?token= to the webhook URL.
    | Used to verify that requests come from your Chatwoot instance.
    */
    'webhook_secret' => env('CHATWOOT_WEBHOOK_SECRET'),

    /*
    |--------------------------------------------------------------------------
    | Workflow Namespace
    |--------------------------------------------------------------------------
    | The namespace where your Workflow classes live.
    | Each class must be named {Name}Workflow and extend ChatwootProvider.
    */
    'workflow_namespace' => env('CHATWOOT_WORKFLOW_NAMESPACE', 'App\\Services\\Chatwoot'),

];
