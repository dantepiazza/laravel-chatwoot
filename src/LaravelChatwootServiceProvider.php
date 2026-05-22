<?php

namespace Dantepiazza\LaravelChatwoot;

use Illuminate\Support\ServiceProvider;

class LaravelChatwootServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(
            __DIR__ . '/../config/chatwoot.php',
            'chatwoot'
        );
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            // Publish config
            $this->publishes([
                __DIR__ . '/../config/chatwoot.php' => config_path('chatwoot.php'),
            ], 'chatwoot-config');

            // Publish example workflow stub
            $this->publishes([
                __DIR__ . '/../stubs/BotWorkflow.stub' => app_path('Services/Chatwoot/BotWorkflow.php'),
            ], 'chatwoot-workflow');
        }

        $this->loadRoutesFrom(__DIR__ . '/../routes/api.php');
    }
}
