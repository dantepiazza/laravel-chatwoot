<?php

namespace Dantepiazza\LaravelChatwoot\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Dantepiazza\LaravelChatwoot\Exceptions\StopFlowException;

class ChatwootWebhookController extends Controller
{
    public function __invoke(Request $request, string $flow)
    {
        $secret = $request->query('token');

        if (! $secret || $secret !== config('chatwoot.webhook_secret')) {
            Log::warning('Chatwoot: unauthorized webhook attempt.', [
                'ip'   => $request->ip(),
                'flow' => $flow,
            ]);

            return api()->unauthorized()->response();
        }

        $namespace = rtrim(config('chatwoot.workflow_namespace'), '\\');
        $className = $namespace . '\\' . Str::studly($flow) . 'Workflow';

        if (! class_exists($className)) {
            return api()->notFound("Workflow [{$flow}] not found.")->response();
        }

        try {
            $workflow = new $className($request->all());
            $workflow->run();
        } catch (StopFlowException) {
            return api()->success('Ok')->response();
        } catch (\Throwable $e) {
            Log::error('Chatwoot: workflow exception.', [
                'workflow' => $className,
                'message'  => $e->getMessage(),
                'file'     => $e->getFile(),
                'line'     => $e->getLine(),
            ]);

            return api()->serverError()->response();
        }

        return api()->success('Ok')->response();
    }
}
