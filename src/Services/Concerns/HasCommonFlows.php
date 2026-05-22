<?php

namespace Dantepiazza\LaravelChatwoot\Services\Concerns;

/**
 * Common high-level flow helpers that can be used in any Workflow.
 *
 * Requires the consuming class to be a ChatwootProvider instance
 * (uses $this->step, $this->action, $this->message, etc.)
 */
trait HasCommonFlows
{
    // -------------------------------------------------------------------------
    // attach()
    // -------------------------------------------------------------------------
    // Manages a multi-message file-upload flow.
    //
    // Usage inside a step method:
    //
    //   if ($this->attach('Please send your documents.', 'previous.step')) {
    //       // All files received – do something and open/close the conversation
    //   }
    //
    // The method returns true only when the user confirms they are done.
    // While waiting it calls stop() internally so execution halts safely.
    // -------------------------------------------------------------------------

    protected function attach(string $message, string $cancelStep = 'welcome.menu'): bool
    {
        $attachButtons   = $this->buildAttachButtons($this->step, $cancelStep);
        $noCancel        = $this->buildAttachButtons($this->step, $cancelStep, withCancel: false);

        if ($this->action === 'attach' && strtolower(trim($this->message)) === 'listo') {
            // User typed "Listo" while in attach mode → confirm
            $this->send('¿Ya terminaste de enviar todos los archivos?', $noCancel['_attach'])
                ->stop();
        }

        if ($this->action === 'continue') {
            $this->send("Podés continuar enviando archivos.\n\nRecordá no enviar texto, solo los archivos.\nCuando termines, escribí *Listo*.")
                ->nextStep($this->step . '[attach]')
                ->stop();
        }

        if ($this->action === 'finish') {
            return true;
        }

        if ($this->action === 'attach') {
            // Waiting for files — do nothing, just stop
            $this->stop();
        }

        // First entry: show instructions
        $this->send($message)
            ->wait(1)
            ->send("No envíes texto, solo los archivos.\nCuando termines, escribí *Listo*.", $attachButtons['_cancel'])
            ->nextStep($this->step . '[attach]')
            ->stop();

        return false; // unreachable but explicit
    }

    // -------------------------------------------------------------------------
    // open()
    // -------------------------------------------------------------------------
    // Assigns tags/team and opens the conversation for a human agent.
    // -------------------------------------------------------------------------

    protected function open(array $tags = [], int $team = 0, string $message = '', string $nextStep = 'welcome.start'): void
    {
        if (count($tags) > 0) {
            $this->tag($tags);
        }

        if ($team > 0) {
            $this->team($team);
        }

        $this->status('open');

        if (! empty($message)) {
            $this->send($message);
        }

        $this->send('Un agente continuará con tu atención a la brevedad.')
            ->nextStep($nextStep)
            ->stop();
    }

    // -------------------------------------------------------------------------
    // goodbye()
    // -------------------------------------------------------------------------
    // Sends a closing message and asks if the user needs anything else.
    // -------------------------------------------------------------------------

    protected function goodbye(string $message, array $buttons): void
    {
        $this->send($message)
            ->nextStep($this->step . '[goodbye]')
            ->send('¿Tenés alguna otra consulta?', $buttons)
            ->stop();
    }

    // -------------------------------------------------------------------------
    // Button builders
    // -------------------------------------------------------------------------

    /**
     * Buttons used across attach steps.
     *
     * Returns an array with two keys:
     *   '_attach' → shown after "Listo" to confirm (no cancel)
     *   '_cancel' → shown on first entry (optional cancel)
     */
    protected function buildAttachButtons(string $step, string $cancelStep, bool $withCancel = true): array
    {
        $done = [
            'Sí, terminé'      => $step . '[finish]',
            'Quiero enviar más' => $step . '[continue]',
        ];

        return [
            '_attach' => $done,
            '_cancel' => $withCancel
                ? array_merge(['Cancelar' => $cancelStep], $done)
                : $done,
        ];
    }

    /**
     * Standard goodbye buttons pointing to a next step.
     */
    protected function buildGoodbyeButtons(string $nextStep): array
    {
        return [
            'goodbye' => [
                'Sí' => $nextStep,
                'No' => 'finish',
            ],
        ];
    }
}
