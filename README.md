# dantepiazza/laravel-chatwoot

Laravel integration for [Chatwoot](https://www.chatwoot.com) — webhook routing, a step-based bot workflow engine and Chatwoot API helpers.

---

## Requirements

- PHP 8.1+
- Laravel 10 / 11 / 12
- [`dantepiazza/laravel-api-response`](https://github.com/dantepiazza/laravel-api-response)

---

## Installation

```bash
composer require dantepiazza/laravel-chatwoot
```

Publish the config file:

```bash
php artisan vendor:publish --tag=chatwoot-config
```

Publish the example workflow:

```bash
php artisan vendor:publish --tag=chatwoot-workflow
```

---

## Environment variables

Add these to your `.env`:

```env
CHATWOOT_URL=https://app.chatwoot.com
CHATWOOT_BOT_TOKEN=
CHATWOOT_AGENT_TOKEN=
CHATWOOT_ACCOUNT_ID=
CHATWOOT_WEBHOOK_SECRET=
```

---

## How it works

### 1. Webhook route

The package registers the following route automatically:

```
POST /v1/chatwoot/{flow}?token={CHATWOOT_WEBHOOK_SECRET}
```

The `{flow}` segment is resolved to a class:

```
bot   →  App\Services\Chatwoot\BotWorkflow
orders →  App\Services\Chatwoot\OrdersWorkflow
```

You can have multiple workflows for different inboxes.

### 2. Creating a workflow

A workflow is a class that extends `ChatwootProvider` and lives in `app/Services/Chatwoot/`.

The published stub (`BotWorkflow.php`) is a ready-to-run example. Here is the minimal structure:

```php
namespace App\Services\Chatwoot;

use Dantepiazza\LaravelChatwoot\Services\ChatwootProvider;

class BotWorkflow extends ChatwootProvider
{
    public function __construct(array $payload)
    {
        $this->default_steps = ['welcome.start', 'finish'];

        $this->default_attributes = ['step' => 'welcome.start'];

        parent::__construct($payload);
    }

    public function run(): void
    {
        $method = 'step_' . str_replace('.', '_', $this->step);

        if (method_exists($this, $method)) {
            $this->$method();
        }
    }

    protected function step_welcome_start(): void
    {
        $this->send('Hello! How can I help you?')->stop();
    }

    protected function step_finish(): void
    {
        $this->send('Thanks! Goodbye 👋')->nextStep('welcome.start')->stop();
    }
}
```

### 3. Steps

Every step is a method named `step_{name}` where dots in the step name become underscores:

| Step name          | Method                        |
|--------------------|-------------------------------|
| `welcome.start`    | `step_welcome_start()`        |
| `docs.start`       | `step_docs_start()`           |
| `affiliate.menu`   | `step_affiliate_menu()`       |

### 4. Navigating between steps

```php
$this->nextStep('some.step');   // saves the step to Chatwoot custom attributes
$this->stop();                  // halts execution (always call at the end of a step)
```

### 5. Sending messages

```php
// Plain text
$this->send('Hello!');

// Interactive button list
$this->send('Choose an option:', [
    'Option A' => 'step.a',
    'Option B' => 'step.b',
]);
```

### 6. Actions

A step can have a sub-state called an **action**, encoded as `step.name[action]`.

```php
$this->step;   // "welcome.menu"
$this->action; // "confirm"
```

This is useful to handle confirmation flows or multi-stage interactions within the same logical step.

### 7. Built-in helpers (via `HasCommonFlows` trait)

#### `attach(string $message, string $cancelStep)`

Manages a multi-message file-upload flow. Returns `true` once the user confirms they have finished sending files.

```php
if ($this->attach('Please send your documents.', 'previous.step')) {
    // Files received
    $this->open(tags: ['support']);
}
```

#### `open(array $tags, int $team, string $message, string $nextStep)`

Adds tags, assigns a team, opens the conversation and notifies the user.

```php
$this->open(tags: ['billing'], team: 2, message: 'An agent will contact you shortly.');
```

#### `goodbye(string $message, array $buttons)`

Sends a closing message and asks if the user needs anything else.

```php
$this->goodbye('Here is your info: ...', $this->buildGoodbyeButtons('welcome.menu'));
```

### 8. Other API methods

| Method                        | Description                                  |
|-------------------------------|----------------------------------------------|
| `$this->status('open')`       | Toggle conversation status                   |
| `$this->tag(['label'])`       | Add labels to the conversation               |
| `$this->team(1)`              | Assign to a team                             |
| `$this->attribute('key', val)`| Set a custom attribute                       |
| `$this->wait(2)`              | Sleep N seconds (useful between messages)    |

---

## Development mode

Set `$this->development = true` in your workflow constructor to allow the bot to respond even when a conversation is `open`. Useful when testing in Chatwoot directly. **Remove before deploying to production.**

---

## Contributing

1. Fork the repository from the `master` branch.
2. Create a branch for your feature or fix.
3. Follow PSR-12 coding standards.
4. Submit a pull request describing your changes.

## License

MIT
