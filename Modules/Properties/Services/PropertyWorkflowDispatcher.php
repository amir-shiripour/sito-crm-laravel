<?php

namespace Modules\Properties\Services;

use Illuminate\Support\Facades\Log;
use Nwidart\Modules\Facades\Module;

class PropertyWorkflowDispatcher
{
    /**
     * Dispatch a workflow event safely only if the Workflows module is installed and enabled.
     */
    public static function dispatch(string $eventKey, string $relatedType, int $relatedId, array $payload = []): void
    {
        try {
            if (class_exists(Module::class) && (!Module::has('Workflows') || !Module::isEnabled('Workflows'))) {
                return;
            }

            if (!class_exists(\Modules\Workflows\Services\WorkflowEngine::class)) {
                return;
            }

            $engine = app(\Modules\Workflows\Services\WorkflowEngine::class);
            $engine->start($eventKey, $relatedType, $relatedId, $payload);
        } catch (\Throwable $e) {
            Log::error("[Properties] Workflow dispatch error ({$eventKey} / {$relatedType}:{$relatedId}): {$e->getMessage()}");
        }
    }
}
