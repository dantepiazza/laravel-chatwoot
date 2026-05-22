<?php

namespace Dantepiazza\LaravelChatwoot\Services;

use GuzzleHttp\Client;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;
use Dantepiazza\LaravelChatwoot\Exceptions\StopFlowException;
use Dantepiazza\LaravelChatwoot\Services\Concerns\HasCommonFlows;

abstract class ChatwootProvider
{
    use HasCommonFlows;

    // -------------------------------------------------------------------------
    // Public state (readable from Workflow subclasses)
    // -------------------------------------------------------------------------

    public string $apiUrl;
    public int|string $accountId;
    public int|string|null $contactId;
    public int|string|null $conversationId;
    public string $step    = '';
    public string $action  = '';
    public string $message = '';
    public string $event   = '';
    public string $status  = '';
    public string $channel = ''; // e.g. Channel::WebWidget | Channel::Whatsapp
    public array  $attributes = [];
    public array  $labels     = [];

    /**
     * Enable development mode:
     *  - Allows the bot to respond even when the conversation is "open"
     *  - Opens pending conversations automatically so they appear in the queue
     */
    public bool $development = false;

    // -------------------------------------------------------------------------
    // Protected / internal
    // -------------------------------------------------------------------------

    protected array   $payload  = [];
    protected Client  $botClient;
    protected Client  $agentClient;

    /**
     * Steps that the bot recognises as navigation targets.
     * When an incoming message matches one of these values exactly, $this->step
     * will be updated to it (useful for WhatsApp button replies).
     *
     * @var string[]
     */
    protected array $default_steps = [];

    /**
     * Step → action → [label => value] mapping used to normalise WhatsApp
     * button replies into the internal step/action notation.
     *
     * @var array<string, array<string, array<string, string>>>
     */
    protected array $default_steps_responses = [];

    /**
     * Attribute defaults that are merged with the conversation's stored
     * custom_attributes on every request.
     *
     * @var array<string, mixed>
     */
    protected array $default_attributes = [];

    // -------------------------------------------------------------------------
    // Bootstrap
    // -------------------------------------------------------------------------

    public function __construct(array $payload)
    {
        $this->payload = $payload;

        $this->apiUrl    = rtrim(config('chatwoot.url'), '/');
        $botKey          = config('chatwoot.bot_token');
        $agentKey        = config('chatwoot.agent_token');
        $this->accountId = config('chatwoot.account_id');

        // Map payload fields
        $this->contactId      = Arr::get($payload, 'conversation.contact_inbox.contact_id');
        $this->conversationId = Arr::get($payload, 'conversation.id');
        $this->status         = Arr::get($payload, 'conversation.status', '');
        $this->channel        = Arr::get($payload, 'conversation.channel', '');
        $this->event          = Arr::get($payload, 'event', '');

        // Merge stored attributes with defaults
        $stored           = Arr::get($payload, 'conversation.custom_attributes', []);
        $this->attributes = array_merge(
            $this->default_attributes,
            is_array($stored) ? $stored : []
        );

        $this->labels = Arr::get($payload, 'conversation.labels', []);

        // Resolve current step and optional action from the stored attribute
        // Format: "some.step" or "some.step[action]"
        $rawStep = $this->attributes['step'] ?? '';
        [$this->step, $this->action] = $this->parseStepAction($rawStep);

        // Build HTTP clients
        $baseUri = "{$this->apiUrl}/api/v1/accounts/{$this->accountId}/";
        $headers = ['Accept' => 'application/json'];

        $this->botClient   = new Client(['base_uri' => $baseUri, 'headers' => array_merge($headers, ['api_access_token' => $botKey])]);
        $this->agentClient = new Client(['base_uri' => $baseUri, 'headers' => array_merge($headers, ['api_access_token' => $agentKey])]);

        // Run subclass init (sets development flag, default_steps, etc.)
        $this->init();

        // Process the incoming message
        $contentType = Arr::get($payload, 'content_type');
        $rawContent  = Arr::get($payload, 'content', '');

        if ($contentType === 'input_select') {
            $this->message = Arr::get($payload, 'content_attributes.submitted_values.0.value', '');
        } else {
            $this->message = $this->normalizeMessage($rawContent);
        }

        // If the message itself encodes a step[action], honour it
        [$msgStep, $msgAction] = $this->parseStepAction($this->message);
        if ($msgStep !== '' && in_array($msgStep, $this->default_steps, strict: true)) {
            $this->step   = $msgStep;
            $this->action = $msgAction;
        } elseif ($this->message !== '' && in_array($this->message, $this->default_steps, strict: true)) {
            $this->step   = $this->message;
            $this->action = '';
        }
    }

    // -------------------------------------------------------------------------
    // Lifecycle hooks
    // -------------------------------------------------------------------------

    /**
     * Called after the HTTP clients are built but before the message is resolved.
     *
     * Override in your Workflow to set $this->development, $this->default_steps,
     * $this->default_steps_responses, and $this->default_attributes BEFORE
     * calling parent::__construct() — or set them here.
     *
     * The default implementation acts as a guard: it stops execution for any
     * event that is not a user-facing incoming message, preventing infinite
     * bot loops.
     */
    protected function init(): void
    {
        sleep(1); // Safety sleep to break runaway loops

        $isPending   = $this->status === 'pending';
        $msgType     = Arr::get($this->payload, 'message_type');
        $contentType = Arr::get($this->payload, 'content_type');

        $isIncomingText  = ($this->event === 'message_created' && $contentType === 'text'         && $msgType === 'incoming');
        $isSelectUpdate  = ($this->event === 'message_updated' && $contentType === 'input_select'  && Arr::has($this->payload, 'content_attributes.submitted_values'));

        if ($this->development) {
            $isPending = true;

            if ($this->status === 'pending' && ($isIncomingText || $isSelectUpdate)) {
                $this->status('open');
            }
        }

        $shouldContinue = $isPending && ($isIncomingText || $isSelectUpdate);

        if (! $shouldContinue) {
            if ($this->event === 'conversation_opened') {
                $this->nextStep('welcome.start');
            }

            $this->stop();
        }
    }

    /**
     * Entry point called by the controller after construction.
     * Override this in your Workflow to dispatch steps.
     */
    public function run(): void
    {
        //
    }

    // -------------------------------------------------------------------------
    // Flow control
    // -------------------------------------------------------------------------

    public function stop(): never
    {
        throw new StopFlowException();
    }

    public function wait(int|float $seconds = 1): static
    {
        sleep((int) $seconds);

        return $this;
    }

    public function nextStep(string $step): static
    {
        $this->step = $step;
        $this->attribute('step', $step);

        return $this;
    }

    public function stepStartsWith(string $prefix): bool
    {
        return str_starts_with($this->step, $prefix);
    }

    // -------------------------------------------------------------------------
    // Chatwoot API actions
    // -------------------------------------------------------------------------

    /**
     * Send a text message, or an interactive button list when $buttons is provided.
     *
     * @param  array<string, string>  $buttons  [label => value]
     */
    public function send(string $message, array $buttons = []): static
    {
        $body = [
            'content'      => $message,
            'message_type' => 'outgoing',
        ];

        if (! empty($buttons)) {
            $items = [];
            foreach ($buttons as $title => $value) {
                $items[] = [
                    'title' => mb_strlen($title) > 20 ? mb_substr($title, 0, 17) . '...' : $title,
                    'value' => $value,
                ];
            }

            $body['content_type']       = 'input_select';
            $body['content_attributes'] = [
                'items' => array_slice($items, 0, 10),
            ];
        }

        try {
            $this->botClient->post("conversations/{$this->conversationId}/messages", [
                'json' => $body,
            ]);
        } catch (\Throwable $e) {
            Log::error('Chatwoot send() failed.', ['error' => $e->getMessage()]);
            $this->stop();
        }

        return $this;
    }

    /**
     * Toggle the conversation status (e.g. 'open', 'resolved', 'pending').
     */
    public function status(string $status): static
    {
        try {
            $this->botClient->post("conversations/{$this->conversationId}/toggle_status", [
                'json' => ['status' => $status],
            ]);
        } catch (\Throwable $e) {
            Log::error('Chatwoot status() failed.', ['error' => $e->getMessage()]);
        }

        return $this;
    }

    /**
     * Set a custom attribute on the conversation.
     */
    public function attribute(string $name, mixed $value): static
    {
        try {
            $this->attributes[$name] = $value;
            $this->agentClient->post("conversations/{$this->conversationId}/custom_attributes", [
                'json' => ['custom_attributes' => $this->attributes],
            ]);
        } catch (\Throwable $e) {
            Log::error('Chatwoot attribute() failed.', ['error' => $e->getMessage()]);
            $this->stop();
        }

        return $this;
    }

    /**
     * Add labels to the conversation.
     *
     * @param  string[]  $tags
     */
    public function tag(array $tags): static
    {
        try {
            $this->labels = array_unique(array_merge($this->labels, $tags));
            $this->agentClient->post("conversations/{$this->conversationId}/labels", [
                'json' => ['labels' => $this->labels],
            ]);
        } catch (\Throwable $e) {
            Log::error('Chatwoot tag() failed.', ['error' => $e->getMessage()]);
        }

        return $this;
    }

    /**
     * Assign the conversation to a team.
     */
    public function team(int $teamId): static
    {
        try {
            $this->agentClient->post("conversations/{$this->conversationId}/assignments", [
                'json' => ['team_id' => $teamId],
            ]);
        } catch (\Throwable $e) {
            Log::error('Chatwoot team() failed.', ['error' => $e->getMessage()]);
        }

        return $this;
    }

    // -------------------------------------------------------------------------
    // Internal helpers
    // -------------------------------------------------------------------------

    /**
     * Parse "some.step[action]" into ['some.step', 'action'].
     * Returns ['raw', ''] when there is no action bracket.
     *
     * @return array{0: string, 1: string}
     */
    private function parseStepAction(string $raw): array
    {
        if (preg_match('/^(.*)\[(.*)\]$/', $raw, $m)) {
            return [$m[1], $m[2]];
        }

        return [$raw, ''];
    }

    private function normalizeMessage(string $raw): string
    {
        return trim(strip_tags($raw));
    }
}
