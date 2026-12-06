<?php

namespace Modules\Workflows\Services;

use Illuminate\Support\Facades\Schema;
use Nwidart\Modules\Facades\Module;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Morilog\Jalali\Jalalian;
use Modules\Workflows\Entities\Workflow;
use Modules\Workflows\Entities\WorkflowStage;
use Modules\Workflows\Entities\WorkflowAction;
use Modules\Workflows\Entities\WorkflowInstance;
use Modules\Workflows\Entities\WorkflowLog;
use Modules\Workflows\Entities\WorkflowTrigger;
use Modules\Workflows\Entities\WorkflowNode;
use Modules\Workflows\Entities\WorkflowEdge;
use Modules\Workflows\Events\NodeReached;
use Modules\Workflows\Events\WorkflowCompleted;
use Modules\Workflows\Services\ConditionEvaluator;

class WorkflowEngine
{
    public function startWorkflow(Workflow $workflow, ?string $relatedType = null, ?int $relatedId = null, array $payload = []): ?WorkflowInstance
    {
        Log::info("[Workflows] Request to start workflow: '{$workflow->key}' for {$relatedType}:{$relatedId}");

        if (!$workflow->is_active) {
            Log::warning("[Workflows] Workflow inactive: '{$workflow->key}'");
            return null;
        }

        $initialStage = $workflow->stages()->where('is_initial', true)->orderBy('sort_order')->first()
            ?: $workflow->stages()->orderBy('sort_order')->first();

        if (! $initialStage) {
            Log::warning("[Workflows] No initial stage found for workflow: '{$workflow->name}'");
            return null;
        }

        return DB::transaction(function () use ($workflow, $initialStage, $relatedType, $relatedId, $payload) {
            $instance = WorkflowInstance::create([
                'workflow_id'      => $workflow->id,
                'related_type'     => $relatedType ?? 'WORKFLOW_SCHEDULE',
                'related_id'       => $relatedId ?? 0,
                'current_stage_id' => $initialStage->id,
                'status'           => WorkflowInstance::STATUS_ACTIVE,
                'started_at'       => now(),
                'created_by'       => Auth::id(),
                'payload'          => $payload, // Store payload if column exists, or handle it in context
            ]);

            // If payload column doesn't exist in WorkflowInstance, we can't store it directly there.
            // But we can pass it to runStageActions.
            // For now, let's assume we pass it via context building.

            Log::info("[Workflows] Instance created: {$instance->id}. Running initial stage actions.");
            $this->runStageActions($instance, $initialStage, $payload);

            if ($initialStage->is_final || $workflow->stages()->count() <= 1) {
                $instance->update([
                    'status'       => WorkflowInstance::STATUS_COMPLETED,
                    'completed_at' => now(),
                ]);
            }

            return $instance;
        });
    }

    public function start($workflow, ?string $relatedType = null, ?int $relatedId = null, array $payload = []): ?WorkflowInstance
    {
        if (class_exists(Module::class) && !Module::isEnabled('Workflows')) {
            return null;
        }

        if (!Schema::hasTable('workflows')) {
            return null;
        }

        if ($workflow instanceof Workflow) {
            return $this->startNodeWorkflow($workflow, $relatedType, $relatedId, $payload);
        }

        $workflowKey = $workflow;

        // 1. Try to find workflow by key (Legacy/Direct trigger)
        $workflowModel = Workflow::where('key', $workflowKey)->first();
        if ($workflowModel) {
            if ($workflowModel->nodes()->exists()) {
                return $this->startNodeWorkflow($workflowModel, $relatedType, $relatedId, $payload);
            }
            return $this->startWorkflow($workflowModel, $relatedType, $relatedId, $payload);
        }

        // 2. Try to find workflows by EVENT trigger
        // We look for workflows that have a trigger of type EVENT with config->event_key matching the workflowKey
        $workflows = Workflow::where('is_active', true)
            ->whereHas('triggers', function ($q) use ($workflowKey) {
                $q->where('type', WorkflowTrigger::TYPE_EVENT)
                  ->where(function ($query) use ($workflowKey) {
                      $query->whereJsonContains('config->event_key', $workflowKey)
                            ->orWhere('config->event_key', $workflowKey);
                  });
            })
            ->with(['triggers' => function ($q) {
                $q->where('type', WorkflowTrigger::TYPE_EVENT);
            }])
            ->get();

        if ($workflows->isEmpty()) {
            Log::warning("[Workflows] No workflow found for key/event: '{$workflowKey}'");
            return null;
        }

        $lastInstance = null;
        foreach ($workflows as $wf) {
            $trigger = $wf->triggers->first(function ($t) use ($workflowKey) {
                $eventKey = $t->config['event_key'] ?? null;
                if (is_array($eventKey)) {
                    return in_array($workflowKey, $eventKey);
                }
                return $eventKey === $workflowKey;
            });

            if ($trigger) {
                $config = $trigger->config;

                // 1. Service Filter
                if ($relatedType === 'APPOINTMENT' && file_exists(base_path('Modules/Booking/Entities/Appointment.php')) && class_exists('Modules\\Booking\\Entities\\Appointment')) {
                    $appt = \Modules\Booking\Entities\Appointment::find($relatedId);
                    if ($appt) {
                        $serviceIds = $config['service_ids'] ?? (isset($config['service_id']) ? [$config['service_id']] : []);
                        $serviceIds = array_filter(array_map('intval', $serviceIds));
                        $serviceOperator = $config['service_operator'] ?? 'IN';

                        if (!empty($serviceIds)) {
                            $inArray = in_array((int)$appt->service_id, $serviceIds, true);
                            if (($serviceOperator === 'IN' && !$inArray) || ($serviceOperator === 'NOT_IN' && $inArray)) {
                                Log::info("[Workflows] Skipping workflow {$wf->name} (ID: {$wf->id}) due to service filter mismatch (Operator: {$serviceOperator}).");
                                continue;
                            }
                        }

                        $providerIds = $config['provider_ids'] ?? (isset($config['provider_id']) ? [$config['provider_id']] : []);
                        $providerIds = array_filter(array_map('intval', $providerIds));
                        $providerOperator = $config['provider_operator'] ?? 'IN';

                        if (!empty($providerIds)) {
                            $inArray = in_array((int)$appt->provider_user_id, $providerIds, true);
                            if (($providerOperator === 'IN' && !$inArray) || ($providerOperator === 'NOT_IN' && $inArray)) {
                                Log::info("[Workflows] Skipping workflow {$wf->name} (ID: {$wf->id}) due to provider filter mismatch (Operator: {$providerOperator}).");
                                continue;
                            }
                        }
                    }
                }

                // 2. Treatment Plan Filter
                if ($relatedType === 'TREATMENT_PLAN' && file_exists(base_path('Modules/Booking/App/Models/TreatmentPlan.php')) && class_exists('Modules\\Booking\\App\\Models\\TreatmentPlan')) {
                    $plan = \Modules\Booking\App\Models\TreatmentPlan::find($relatedId);
                    if ($plan) {
                        // Previous status filter
                        $prevStatuses = $config['tp_prev_statuses'] ?? [];
                        $prevStatuses = array_filter(array_map('strval', $prevStatuses));
                        if (!empty($prevStatuses)) {
                            $prevStatus = $payload['previous_status'] ?? null;
                            if (!in_array((string)$prevStatus, $prevStatuses, true)) {
                                Log::info("[Workflows] Skipping workflow {$wf->name} (ID: {$wf->id}) due to treatment plan previous status filter mismatch.");
                                continue;
                            }
                        }

                        // Amount filter
                        $minAmount = isset($config['tp_min_amount']) && $config['tp_min_amount'] !== '' ? (float)$config['tp_min_amount'] : null;
                        $maxAmount = isset($config['tp_max_amount']) && $config['tp_max_amount'] !== '' ? (float)$config['tp_max_amount'] : null;

                        if ($minAmount !== null && $plan->final_payable < $minAmount) {
                            Log::info("[Workflows] Skipping workflow {$wf->name} (ID: {$wf->id}) because amount {$plan->final_payable} is less than min {$minAmount}.");
                            continue;
                        }
                        if ($maxAmount !== null && $plan->final_payable > $maxAmount) {
                            Log::info("[Workflows] Skipping workflow {$wf->name} (ID: {$wf->id}) because amount {$plan->final_payable} is greater than max {$maxAmount}.");
                            continue;
                        }
                    }
                }

                // 3. Client Filter
                if ($relatedType === 'CLIENT') {
                    $client = \Modules\Clients\Entities\Client::find($relatedId);
                    if ($client) {
                        // 3.1 Current Status Filter
                        $currentStatuses = $config['client_current_statuses'] ?? [];
                        $currentStatuses = array_filter(array_map('strval', $currentStatuses));
                        if (!empty($currentStatuses)) {
                            $currentStatus = $payload['current_status'] ?? ($client->status?->key ?? null);
                            $currentStatus = $currentStatus !== null ? (string)$currentStatus : '';
                            $currentOperator = $config['client_current_status_operator'] ?? 'IN';
                            $inArray = in_array($currentStatus, $currentStatuses, true);
                            if (($currentOperator === 'IN' && !$inArray) || ($currentOperator === 'NOT_IN' && $inArray)) {
                                Log::info("[Workflows] Skipping workflow {$wf->name} (ID: {$wf->id}) due to client current status filter mismatch (Operator: {$currentOperator}).");
                                continue;
                            }
                        }

                        // 3.2 Previous Status Filter
                        $prevStatuses = $config['client_prev_statuses'] ?? [];
                        $prevStatuses = array_filter(array_map('strval', $prevStatuses));
                        if (!empty($prevStatuses)) {
                            $prevStatus = $payload['previous_status'] ?? null;
                            $prevStatus = $prevStatus !== null ? (string)$prevStatus : null;
                            $prevOperator = $config['client_prev_status_operator'] ?? 'IN';
                            
                            if ($prevStatus === null) {
                                if ($prevOperator === 'IN') {
                                    Log::info("[Workflows] Skipping workflow {$wf->name} (ID: {$wf->id}) due to client previous status filter mismatch (Operator: IN but previous status is null).");
                                    continue;
                                }
                            } else {
                                $inArray = in_array($prevStatus, $prevStatuses, true);
                                if (($prevOperator === 'IN' && !$inArray) || ($prevOperator === 'NOT_IN' && $inArray)) {
                                    Log::info("[Workflows] Skipping workflow {$wf->name} (ID: {$wf->id}) due to client previous status filter mismatch (Operator: {$prevOperator}).");
                                    continue;
                                }
                            }
                        }
                    }
                }

                // 4. Call Filter
                if ($relatedType === 'CLIENT_CALL' && class_exists(\Modules\ClientCalls\Entities\ClientCall::class)) {
                    $call = \Modules\ClientCalls\Entities\ClientCall::find($relatedId);
                    if ($call) {
                        // Direction filter
                        $directions = $config['call_directions'] ?? [];
                        if (!empty($directions) && !in_array($call->direction, $directions, true)) {
                            Log::info("[Workflows] Skipping workflow {$wf->name} due to call direction filter mismatch.");
                            continue;
                        }
                        
                        // Status filter
                        $callStatuses = $config['call_statuses'] ?? [];
                        $callStatuses = array_filter(array_map('strval', $callStatuses));
                        if (!empty($callStatuses)) {
                            $callStatus = (string)$call->status;
                            $callOperator = $config['call_status_operator'] ?? 'IN';
                            $inArray = in_array($callStatus, $callStatuses, true);
                            if (($callOperator === 'IN' && !$inArray) || ($callOperator === 'NOT_IN' && $inArray)) {
                                Log::info("[Workflows] Skipping workflow {$wf->name} due to call status filter mismatch.");
                                continue;
                            }
                        }
                    }
                }

                // 5. Properties / Rental Booking Filters
                if ($relatedType === 'RENTAL_BOOKING' && $this->isPropertiesActive() && class_exists(\Modules\Properties\Entities\PropertyRentalBooking::class)) {
                    $rb = \Modules\Properties\Entities\PropertyRentalBooking::find($relatedId);
                    if ($rb) {
                        $propIds = array_filter(array_map('intval', (array)($config['rental_property_ids'] ?? [])));
                        if (!empty($propIds) && !in_array((int)$rb->property_id, $propIds, true)) {
                            Log::info("[Workflows] Skipping workflow {$wf->name} due to rental property filter mismatch.");
                            continue;
                        }
                        $hostIds = array_filter(array_map('intval', (array)($config['rental_host_ids'] ?? [])));
                        if (!empty($hostIds) && !in_array((int)$rb->host_id, $hostIds, true)) {
                            Log::info("[Workflows] Skipping workflow {$wf->name} due to rental host filter mismatch.");
                            continue;
                        }
                    }
                }

                if ($relatedType === 'PROPERTY' && $this->isPropertiesActive() && class_exists(\Modules\Properties\Entities\Property::class)) {
                    $prop = \Modules\Properties\Entities\Property::find($relatedId);
                    if ($prop) {
                        $listingTypes = array_filter(array_map('strval', (array)($config['property_listing_types'] ?? [])));
                        if (!empty($listingTypes) && !in_array((string)$prop->listing_type, $listingTypes, true)) {
                            Log::info("[Workflows] Skipping workflow {$wf->name} due to property listing_type filter mismatch.");
                            continue;
                        }
                        $hostIds = array_filter(array_map('intval', (array)($config['rental_host_ids'] ?? [])));
                        if (!empty($hostIds) && !in_array((int)$prop->host_id, $hostIds, true)) {
                            Log::info("[Workflows] Skipping workflow {$wf->name} due to property host filter mismatch.");
                            continue;
                        }
                    }
                }

                // 5. Task / FollowUp Filter
                if (($relatedType === 'TASK' || $relatedType === 'FOLLOW_UP') && class_exists(\Modules\Tasks\Entities\Task::class)) {
                    $task = \Modules\Tasks\Entities\Task::find($relatedId);
                    if ($task) {
                        $prefix = $relatedType === 'FOLLOW_UP' ? 'followup' : 'task';
                        
                        // Status filter
                        $taskStatuses = $config["{$prefix}_statuses"] ?? [];
                        $taskStatuses = array_filter(array_map('strval', $taskStatuses));
                        if (!empty($taskStatuses)) {
                            $taskStatus = (string)$task->status;
                            $taskOperator = $config["{$prefix}_status_operator"] ?? 'IN';
                            $inArray = in_array($taskStatus, $taskStatuses, true);
                            if (($taskOperator === 'IN' && !$inArray) || ($taskOperator === 'NOT_IN' && $inArray)) {
                                Log::info("[Workflows] Skipping workflow {$wf->name} due to {$relatedType} status filter mismatch.");
                                continue;
                            }
                        }

                        // Priority filter
                        $taskPriorities = $config["{$prefix}_priorities"] ?? [];
                        $taskPriorities = array_filter(array_map('strval', $taskPriorities));
                        if (!empty($taskPriorities)) {
                            $taskPriority = (string)$task->priority;
                            $taskOperator = $config["{$prefix}_priority_operator"] ?? 'IN';
                            $inArray = in_array($taskPriority, $taskPriorities, true);
                            if (($taskOperator === 'IN' && !$inArray) || ($taskOperator === 'NOT_IN' && $inArray)) {
                                Log::info("[Workflows] Skipping workflow {$wf->name} due to {$relatedType} priority filter mismatch.");
                                continue;
                            }
                        }
                    }
                }

                // 6. Services Filter
                if ($relatedType === 'SERVICE' && class_exists(\Modules\Services\App\Http\Models\Service::class)) {
                    $service = \Modules\Services\App\Http\Models\Service::find($relatedId);
                    if ($service) {
                        $serviceStatuses = $config['service_statuses'] ?? [];
                        $serviceStatuses = array_filter(array_map('strval', $serviceStatuses));
                        if (!empty($serviceStatuses) && !in_array((string)$service->status?->name, $serviceStatuses, true)) {
                            Log::info("[Workflows] Skipping workflow {$wf->name} due to service status filter mismatch.");
                            continue;
                        }
                    }
                }

                if ($relatedType === 'INVOICE' && class_exists(\Modules\Services\App\Http\Models\Invoice::class)) {
                    $invoice = \Modules\Services\App\Http\Models\Invoice::find($relatedId);
                    if ($invoice) {
                        if ($wf->key === 'system_invoice_created' && empty($invoice->invoice_number)) {
                            Log::info("[Workflows] Skipping workflow {$wf->name} because invoice #{$invoice->id} is a proforma.");
                            continue;
                        }

                        $invoiceStatuses = $config['invoice_statuses'] ?? [];
                        $invoiceStatuses = array_filter(array_map('strval', $invoiceStatuses));
                        if (!empty($invoiceStatuses) && !in_array((string)$invoice->status?->name, $invoiceStatuses, true)) {
                            Log::info("[Workflows] Skipping workflow {$wf->name} due to invoice status filter mismatch.");
                            continue;
                        }

                        $paymentStatuses = $config['payment_statuses'] ?? [];
                        $paymentStatuses = array_filter(array_map('strval', $paymentStatuses));
                        if (!empty($paymentStatuses) && !in_array((string)$invoice->status?->name, $paymentStatuses, true)) {
                            Log::info("[Workflows] Skipping workflow {$wf->name} due to payment status filter mismatch.");
                            continue;
                        }
                    }
                }

                if ($relatedType === 'ORDER' && class_exists(\Modules\Services\App\Http\Models\Order::class)) {
                    $order = \Modules\Services\App\Http\Models\Order::find($relatedId);
                    if ($order) {
                        $orderStatuses = $config['order_statuses'] ?? [];
                        $orderStatuses = array_filter(array_map('strval', $orderStatuses));
                        if (!empty($orderStatuses) && !in_array((string)$order->status?->name, $orderStatuses, true)) {
                            Log::info("[Workflows] Skipping workflow {$wf->name} due to order status filter mismatch.");
                            continue;
                        }
                    }
                }

                if ($relatedType === 'PAYMENT' && class_exists(\Modules\Services\App\Http\Models\Payment::class)) {
                    $payment = \Modules\Services\App\Http\Models\Payment::find($relatedId);
                    if ($payment) {
                        $paymentStatuses = $config['payment_statuses'] ?? [];
                        $paymentStatuses = array_filter(array_map('strval', $paymentStatuses));
                        if (!empty($paymentStatuses)) {
                            $currentStatus = (string)($payment->status ?? '');
                            $statusMappings = [
                                'pending'   => ['pending', 'در انتظار تایید', 'در انتظار پرداخت'],
                                'paid'      => ['paid', 'پرداخت شده', 'موفق'],
                                'canceled'  => ['canceled', 'cancelled', 'لغو شده', 'رد شده'],
                            ];
                            $matched = in_array($currentStatus, $paymentStatuses, true);
                            if (!$matched && isset($statusMappings[$currentStatus])) {
                                foreach ($paymentStatuses as $pst) {
                                    if (in_array(trim($pst), $statusMappings[$currentStatus], true)) {
                                        $matched = true;
                                        break;
                                    }
                                }
                            }
                            if (!$matched) {
                                Log::info("[Workflows] Skipping workflow {$wf->name} due to payment status filter mismatch.");
                                continue;
                            }
                        }
                    }
                }
            }

            if ($wf->nodes()->exists()) {
                $lastInstance = $this->startNodeWorkflow($wf, $relatedType, $relatedId, $payload);
            } else {
                $lastInstance = $this->startWorkflow($wf, $relatedType, $relatedId, $payload);
            }
        }

        return $lastInstance;
    }

    public function startNodeWorkflow(Workflow $workflow, $subjectType, $subjectId, array $payload = [], ?int $parentInstanceId = null): ?WorkflowInstance
    {
        Log::info("[Workflows] Starting node-based workflow: '{$workflow->key}' for {$subjectType}:{$subjectId}");

        if (!$workflow->is_active) {
            Log::warning("[Workflows] Workflow inactive: '{$workflow->key}'");
            return null;
        }

        $startNode = $workflow->nodes()->where('type', WorkflowNode::TYPE_START)->first();

        if (!$startNode) {
            Log::warning("[Workflows] No START node found for workflow: '{$workflow->name}'");
            return null;
        }

        return DB::transaction(function () use ($workflow, $startNode, $subjectType, $subjectId, $payload, $parentInstanceId) {
            $instance = WorkflowInstance::create([
                'workflow_id'        => $workflow->id,
                'parent_instance_id' => $parentInstanceId,
                'related_type'       => $subjectType,
                'related_id'         => $subjectId,
                'current_node_id'    => $startNode->id,
                'status'             => WorkflowInstance::STATUS_ACTIVE,
                'started_at'         => now(),
                'created_by'         => Auth::id() ?? 1,
            ]);

            Log::info("[Workflows] Node-based Instance created: {$instance->id}. Current node: START ({$startNode->id})");

            WorkflowLog::create([
                'instance_id' => $instance->id,
                'from_node_id' => null,
                'to_node_id' => $startNode->id,
                'transition_type' => 'START',
                'run_at' => now(),
                'user_id' => Auth::id()
            ]);

            $context = $this->buildContextData($instance, $payload);

            event(new NodeReached($instance, $startNode, $context));

            $this->advance($instance, $context);

            return $instance;
        });
    }

    public function advance(WorkflowInstance $instance, array $context = []): void
    {
        if ($instance->status !== WorkflowInstance::STATUS_ACTIVE) {
            Log::warning("[Workflows] Cannot advance inactive workflow instance {$instance->id}");
            return;
        }

        $currentNode = $instance->currentNode;
        if (!$currentNode) {
            Log::warning("[Workflows] Workflow instance {$instance->id} has no current node.");
            return;
        }

        Log::info("[Workflows] Advancing instance {$instance->id} from node ID {$currentNode->id} ({$currentNode->name}, Type: {$currentNode->type})");

        if (empty($context)) {
            $context = $this->buildContextData($instance);
        }

        $edges = WorkflowEdge::where('source_node_id', $currentNode->id)->get();
        if ($edges->isEmpty()) {
            Log::info("[Workflows] Node ID {$currentNode->id} has no outgoing edges.");
            if ($currentNode->type === WorkflowNode::TYPE_END) {
                $this->completeWorkflow($instance, $context);
            }
            return;
        }

        $evaluator = new ConditionEvaluator();
        $matchedEdge = null;

        if ($currentNode->type === WorkflowNode::TYPE_CONDITION) {
            $nodeExpr = $currentNode->config['condition_expression'] ?? null;
            
            $varName = $nodeExpr ?: 'condition_result';
            if ($nodeExpr && str_contains($nodeExpr, '=')) {
                $varName = trim(explode('=', $nodeExpr, 2)[0]);
            }
            
            $resolvedValue = $evaluator->resolveValue($varName, $context);
            if ($resolvedValue === null) {
                Log::info("[Workflows] Node ID {$currentNode->id} condition variable '{$varName}' is missing. Pausing workflow for user input.");
                return;
            }

            if (empty($nodeExpr)) {
                $nodeResult = in_array($resolvedValue, [true, 'true', 1, '1'], true);
            } else {
                $nodeResult = $evaluator->evaluate($nodeExpr, $context);
            }

            Log::info("[Workflows] Node ID {$currentNode->id} condition expression '" . ($nodeExpr ?: 'NULL') . "' evaluated to " . ($nodeResult ? 'TRUE' : 'FALSE'));

            // Clean transient choice from context to prevent state pollution in chained condition nodes
            if (isset($context['tokens'][$varName])) {
                unset($context['tokens'][$varName]);
            }
            if (isset($context['tokens']['condition_result'])) {
                unset($context['tokens']['condition_result']);
            }
            if (isset($context[$varName])) {
                unset($context[$varName]);
            }
            if (isset($context['condition_result'])) {
                unset($context['condition_result']);
            }

            foreach ($edges as $edge) {
                $edgeCond = trim($edge->condition);
                // Map common Persian/English yes/no values to boolean
                $isYesEdge = in_array(strtolower($edgeCond), ['بله', 'yes', 'true', '1']);
                $isNoEdge = in_array(strtolower($edgeCond), ['خیر', 'no', 'false', '0']);

                if (($nodeResult && $isYesEdge) || (!$nodeResult && $isNoEdge)) {
                    $matchedEdge = $edge;
                    break;
                }
            }
        } else {
            foreach ($edges as $edge) {
                if ($evaluator->evaluate($edge->condition, $context)) {
                    $matchedEdge = $edge;
                    break;
                }
            }
        }

        if (!$matchedEdge) {
            Log::warning("[Workflows] No matching transition edge found from node ID {$currentNode->id} for instance {$instance->id}");
            return;
        }

        $targetNode = WorkflowNode::find($matchedEdge->target_node_id);
        if (!$targetNode) {
            Log::error("[Workflows] Target node ID {$matchedEdge->target_node_id} not found for edge ID {$matchedEdge->id}");
            return;
        }

        DB::transaction(function () use ($instance, $currentNode, $targetNode, $context) {
            WorkflowLog::create([
                'instance_id' => $instance->id,
                'from_node_id' => $currentNode->id,
                'to_node_id' => $targetNode->id,
                'transition_type' => 'ADVANCE',
                'run_at' => now(),
                'user_id' => Auth::id()
            ]);

            $instance->current_node_id = $targetNode->id;
            $instance->save();
            $instance->unsetRelation('currentNode');

            Log::info("[Workflows] Instance {$instance->id} transitioned to node ID {$targetNode->id} ({$targetNode->name})");

            event(new NodeReached($instance, $targetNode, $context));
            try {
                event(new \Modules\Workflows\Events\PatientStageAdvanced($instance, $context));
            } catch (\Throwable $e) {
                Log::warning("[Workflows] Failed to broadcast PatientStageAdvanced event: " . $e->getMessage());
            }

            if ($targetNode->type === WorkflowNode::TYPE_END) {
                $this->completeWorkflow($instance, $context);
            }
        });

        // Chained auto-advance for CONDITION or START nodes
        if ($targetNode->type === WorkflowNode::TYPE_CONDITION || $targetNode->type === WorkflowNode::TYPE_START) {
            Log::info("[Workflows] Chaining auto-advance for node ID {$targetNode->id} (Type: {$targetNode->type})");
            $this->advance($instance, $context);
        }
    }

    protected function completeWorkflow(WorkflowInstance $instance, array $context): void
    {
        $instance->status = WorkflowInstance::STATUS_COMPLETED;
        $instance->completed_at = now();
        $instance->save();

        Log::info("[Workflows] Workflow instance {$instance->id} reached END node. Status set to COMPLETED.");

        event(new WorkflowCompleted($instance, $context));
        try {
            event(new \Modules\Workflows\Events\PatientStageAdvanced($instance, $context));
        } catch (\Throwable $e) {
            Log::warning("[Workflows] Failed to broadcast PatientStageAdvanced event on complete: " . $e->getMessage());
        }
    }

    public function goBack(WorkflowInstance $instance): void
    {
        if ($instance->status !== WorkflowInstance::STATUS_ACTIVE) {
            Log::warning("[Workflows] Cannot go back on an inactive workflow instance {$instance->id}");
            return;
        }

        $currentNode = $instance->currentNode;
        if (!$currentNode) {
            return;
        }

        // Find the last transition to this node
        $lastLog = WorkflowLog::where('instance_id', $instance->id)
            ->where('to_node_id', $currentNode->id)
            ->where('transition_type', 'ADVANCE')
            ->orderByDesc('id')
            ->first();

        if (!$lastLog || !$lastLog->from_node_id) {
            Log::warning("[Workflows] No valid previous node found for instance {$instance->id}");
            return;
        }

        DB::transaction(function () use ($instance, $currentNode, $lastLog) {
            // Cancel tasks created at current node
            $tasksToCancel = \Modules\Tasks\Entities\Task::where('meta->workflow_instance_id', $instance->id)
                ->where('meta->workflow_node_id', $currentNode->id)
                ->whereIn('status', [\Modules\Tasks\Entities\Task::STATUS_TODO, \Modules\Tasks\Entities\Task::STATUS_IN_PROGRESS])
                ->get();
            
            foreach ($tasksToCancel as $taskToCancel) {
                $taskToCancel->update([
                    'status' => \Modules\Tasks\Entities\Task::STATUS_CANCELED,
                    'completed_at' => now()
                ]);
            }

            WorkflowLog::create([
                'instance_id' => $instance->id,
                'from_node_id' => $currentNode->id,
                'to_node_id' => $lastLog->from_node_id,
                'transition_type' => 'BACK',
                'run_at' => now(),
                'user_id' => Auth::id()
            ]);

            $instance->current_node_id = $lastLog->from_node_id;
            $instance->save();
            $instance->unsetRelation('currentNode');

            Log::info("[Workflows] Instance {$instance->id} reverted to node ID {$lastLog->from_node_id}");
        });
    }

    public function moveToStage(WorkflowInstance $instance, WorkflowStage $stage): void
    {
        DB::transaction(function () use ($instance, $stage) {
            $instance->current_stage_id = $stage->id;
            $instance->save();

            $this->runStageActions($instance, $stage);
        });
    }

    protected function runStageActions(WorkflowInstance $instance, WorkflowStage $stage, array $payload = []): void
    {
        $actions = $stage->actions()->orderBy('sort_order')->get();
        Log::info("[Workflows] Found " . $actions->count() . " actions for stage: {$stage->name}");

        $context = $this->buildContextData($instance, $payload);

        foreach ($actions as $action) {
            try {
                $result = $this->runAction($instance, $stage, $action, $context);

                WorkflowLog::create([
                    'instance_id' => $instance->id,
                    'stage_id'    => $stage->id,
                    'action_type' => $action->action_type,
                    'data'        => ['config' => $action->config, 'result' => $result],
                    'run_at'      => now(),
                    'user_id'     => Auth::id(),
                ]);
            } catch (\Throwable $e) {
                Log::error('[Workflows] action failed', [
                    'instance_id' => $instance->id,
                    'stage_id'    => $stage->id,
                    'action_id'   => $action->id,
                    'error'       => $e->getMessage(),
                    'trace'       => $e->getTraceAsString(),
                ]);
            }
        }
    }

    public function executeNodeAction(WorkflowInstance $instance, WorkflowNode $node, array $context): array
    {
        $action = new WorkflowAction([
            'action_type' => $node->config['action_type'] ?? 'TASK',
            'config' => $node->config,
        ]);
        $action->id = $node->id;
        
        $stage = new WorkflowStage();
        $stage->id = 0;
        
        return $this->runAction($instance, $stage, $action, $context);
    }

    protected function runAction(WorkflowInstance $instance, WorkflowStage $stage, WorkflowAction $action, array $context): array
    {
        $config = $action->config ?? [];
        $result = ['status' => 'skipped'];
        $deps = config('workflows.dependencies', []);

        Log::info("[Workflows] Running action ID: {$action->id} Type: {$action->action_type}", ['config' => $config]);

        // Base date for offsets: appointment start time if available, otherwise workflow start time
        $baseDate = $context['appointment']->start_at_utc ?? $instance->started_at ?? now();

        // Resolve target user/assignee for Tasks/FollowUps
        $targetUserId = Auth::id();
        $assigneeTarget = $config['assignee_target'] ?? 'CURRENT_USER';

        if ($assigneeTarget === 'APPOINTMENT_PROVIDER' && isset($context['appointment'])) {
            $targetUserId = $context['appointment']->provider_user_id ?? $targetUserId;
        } elseif ($assigneeTarget === 'SPECIFIC_USER' && !empty($config['assignee_id'])) {
            $targetUserId = $config['assignee_id'];
        } elseif ($assigneeTarget === 'TREATMENT_PLAN_CREATOR' && isset($context['treatment_plan'])) {
            $targetUserId = $context['treatment_plan']->user_id ?? $targetUserId;
        } elseif ($assigneeTarget === 'TREATMENT_PLAN_CLIENT_ASSIGNEE' && isset($context['treatment_plan'])) {
            $targetUserId = $context['treatment_plan']->client_id ?? $targetUserId;
        } elseif (str_starts_with($assigneeTarget, 'TREATMENT_PLAN_ROLE_')) {
            $roleId = (int) str_replace('TREATMENT_PLAN_ROLE_', '', $assigneeTarget);
            $assignedUsers = $context['assigned_users_by_role'][$roleId] ?? [];
            if (!empty($assignedUsers)) {
                $targetUserId = $assignedUsers[0]['user_id'];
            }
        } elseif ($assigneeTarget === 'CLIENT_CREATOR' && isset($context['client'])) {
            $targetUserId = $context['client']->created_by ?? $targetUserId;
        } elseif ($assigneeTarget === 'CLIENT_ASSIGNED_USER' && isset($context['client'])) {
            $assignedUser = $context['client']->users()->first();
            $targetUserId = $assignedUser?->id ?? $targetUserId;
        } elseif ($assigneeTarget === 'CALL_CREATOR' && isset($context['call'])) {
            $targetUserId = $context['call']->user_id ?? $targetUserId;
        } elseif (($assigneeTarget === 'TASK_CREATOR' || $assigneeTarget === 'FOLLOWUP_CREATOR') && (isset($context['task']) || isset($context['followup']))) {
            $taskObj = $context['task'] ?? $context['followup'];
            $targetUserId = $taskObj->creator_id ?? $targetUserId;
        } elseif (($assigneeTarget === 'TASK_ASSIGNEE' || $assigneeTarget === 'FOLLOWUP_ASSIGNEE') && (isset($context['task']) || isset($context['followup']))) {
            $taskObj = $context['task'] ?? $context['followup'];
            $targetUserId = $taskObj->assignee_id ?? $targetUserId;
        } elseif ($assigneeTarget === 'INVOICE_CREATOR' && isset($context['invoice'])) {
            $targetUserId = $context['invoice']->created_by ?? $targetUserId;
        } elseif ($assigneeTarget === 'ORDER_CREATOR' && isset($context['order'])) {
            $targetUserId = $context['order']->created_by ?? $targetUserId;
        } elseif (in_array($assigneeTarget, ['RENTAL_HOST', 'PROPERTY_HOST', 'HOST_USER'], true)) {
            if (isset($context['property_host'])) {
                $targetUserId = $context['property_host']->user_id ?? $targetUserId;
            } elseif (isset($context['rental_booking'])) {
                $targetUserId = $context['rental_booking']->host?->user_id ?? $targetUserId;
            } elseif (isset($context['property'])) {
                $targetUserId = $context['property']->host?->user_id ?? $targetUserId;
            }
        } elseif ($assigneeTarget === 'PROPERTY_AGENT' && isset($context['property'])) {
            $targetUserId = $context['property']->agent_id ?? $context['property']->created_by ?? $targetUserId;
        } elseif ($assigneeTarget === 'PROPERTY_CREATOR' && isset($context['property'])) {
            $targetUserId = $context['property']->created_by ?? $targetUserId;
        }

        switch ($action->action_type) {
            case WorkflowAction::TYPE_CREATE_TASK:
            case WorkflowAction::TYPE_CREATE_FOLLOWUP:
                $isTask = $action->action_type === WorkflowAction::TYPE_CREATE_TASK;
                $module = $isTask ? ($deps['tasks'] ?? null) : ($deps['followups'] ?? null);
                $class = $isTask ? 'Modules\\Tasks\\Entities\\Task' : 'Modules\\FollowUps\\Entities\\FollowUp';

                if ($this->isModuleEnabled($module) && class_exists($class)) {
                    $Model = $class;

                    $dueAt = $this->calcTaskDueAt($targetUserId, (int)($config['offset_days'] ?? 0), $baseDate);
                    $title = $this->renderTemplate($config['title'] ?? $stage->name, $context);
                    $description = $this->renderTemplate($config['description'] ?? '', $context);

                    $clientId = $this->resolveClientId($instance);
                    $taskRelatedType = $clientId ? 'CLIENT' : $instance->related_type;
                    $taskRelatedId = $clientId ?: $instance->related_id;

                    try {
                        $task = $Model::create([
                            'title'        => $title,
                            'description'  => $description,
                            'task_type'    => $isTask ? ($config['task_type'] ?? 'GENERAL') : 'FOLLOW_UP',
                            'assignee_id'  => $targetUserId,
                            'creator_id'   => $instance->created_by ?: Auth::id(),
                            'status'       => $config['status'] ?? 'TODO',
                            'priority'     => $config['priority'] ?? ($isTask ? 'MEDIUM' : 'HIGH'),
                            'due_at'       => $dueAt,
                            'related_type' => $taskRelatedType,
                            'related_id'   => $taskRelatedId,
                            'meta'         => [
                                'workflow_instance_id' => $instance->id,
                                'auto_advance'         => (bool) ($config['auto_advance'] ?? true),
                                'related_target'       => $clientId ? 'client' : 'none',
                                'related_client_ids'   => $clientId ? [$clientId] : [],
                            ]
                        ]);
                        Log::info("[Workflows] Task created successfully. ID: {$task->id} linked to client ID {$taskRelatedId}");
                        $result = ['status' => 'created', 'task_id' => $task->id];
                    } catch (\Exception $e) {
                        Log::error("[Workflows] Task creation threw exception: " . $e->getMessage());
                        throw $e;
                    }
                } else {
                    Log::warning("[Workflows] Module $module not enabled or class $class not found.");
                }
                break;

            case WorkflowAction::TYPE_SEND_NOTIFICATION:
                $message = $this->renderTemplate($config['message'] ?? ('اجرای مرحله '.$stage->name), $context);
                Log::info('[Workflows] notification template rendered', [
                    'instance_id' => $instance->id,
                    'message'     => $message,
                ]);

                $notifTarget = $config['notification_target'] ?? 'CURRENT_USER';

                // Resolve Action URL (direct link to the relevant resource, e.g. invoice)
                $actionUrl = null;
                if (isset($context['invoice']) && !empty($context['invoice']->id)) {
                    $actionUrl = '/user/services/invoices/' . $context['invoice']->id;
                } elseif (isset($context['payment']) && !empty($context['payment']->invoice_id)) {
                    $actionUrl = '/user/services/invoices/' . $context['payment']->invoice_id;
                } elseif (isset($context['order']) && !empty($context['order']->id)) {
                    $actionUrl = '/user/services/orders/' . $context['order']->id;
                } elseif (isset($context['client']) && !empty($context['client']->id)) {
                    $actionUrl = '/user/clients/' . $context['client']->id;
                } elseif (isset($context['rental_booking']) && !empty($context['rental_booking']->id)) {
                    $actionUrl = '/user/properties/bookings/' . $context['rental_booking']->id;
                } elseif (isset($context['property']) && !empty($context['property']->id)) {
                    $actionUrl = '/user/properties/' . $context['property']->id . '/edit';
                } elseif (isset($context['property_host']) && !empty($context['property_host']->id)) {
                    $actionUrl = '/user/properties/hosts/admin';
                }

                // Check if target is a system Role (e.g. ROLE_1, ROLE_2)
                if (str_starts_with($notifTarget, 'ROLE_')) {
                    $roleId = (int) str_replace('ROLE_', '', $notifTarget);
                    $recipients = collect();
                    if (class_exists(\Spatie\Permission\Models\Role::class)) {
                        $role = \Spatie\Permission\Models\Role::findById($roleId);
                        $recipients = $role ? $role->users : collect();
                    }
                    if ($recipients->isEmpty()) {
                        $recipients = \App\Models\User::whereHas('roles', function ($q) use ($roleId) {
                            $q->where('id', $roleId);
                        })->get();
                    }

                    if ($recipients->isNotEmpty() && class_exists(\Modules\Workflows\Notifications\SystemNotification::class)) {
                        $title = 'گردش کار: ' . ($instance->workflow->name ?? 'اعلان سیستم');
                        $sentCount = 0;
                        foreach ($recipients as $recipientUser) {
                            $recipientUser->notify(new \Modules\Workflows\Notifications\SystemNotification($title, $message, $actionUrl));
                            $sentCount++;
                            Log::info("[Workflows] Sent system notification to Role User ID {$recipientUser->id} (Role ID: {$roleId})");
                        }
                        $result = ['status' => 'sent', 'recipients_count' => $sentCount];
                    } else {
                        Log::warning("[Workflows] No recipients found for Role ID: {$roleId}");
                        $result = ['status' => 'role_empty'];
                    }
                    break;
                }

                $notifUserId = Auth::id() ?: ($instance->created_by ?? null);

                if ($notifTarget === 'APPOINTMENT_PROVIDER' && isset($context['appointment'])) {
                    $notifUserId = $context['appointment']->provider_user_id ?? $notifUserId;
                } elseif ($notifTarget === 'SPECIFIC_USER' && !empty($config['notification_target_user_id'])) {
                    $notifUserId = $config['notification_target_user_id'];
                } elseif ($notifTarget === 'TREATMENT_PLAN_CREATOR' && isset($context['treatment_plan'])) {
                    $notifUserId = $context['treatment_plan']->user_id ?? $notifUserId;
                } elseif ($notifTarget === 'TREATMENT_PLAN_CLIENT_ASSIGNEE' && isset($context['treatment_plan'])) {
                    $notifUserId = $context['treatment_plan']->client_id ?? $notifUserId;
                } elseif (str_starts_with($notifTarget, 'TREATMENT_PLAN_ROLE_')) {
                    $roleId = (int) str_replace('TREATMENT_PLAN_ROLE_', '', $notifTarget);
                    $assignedUsers = $context['assigned_users_by_role'][$roleId] ?? [];
                    if (!empty($assignedUsers)) {
                        $notifUserId = $assignedUsers[0]['user_id'];
                    }
                } elseif ($notifTarget === 'CLIENT_CREATOR' && isset($context['client'])) {
                    $notifUserId = $context['client']->created_by ?? $notifUserId;
                } elseif ($notifTarget === 'CLIENT_ASSIGNED_USER' && isset($context['client'])) {
                    $assignedUser = $context['client']->users()->first();
                    $notifUserId = $assignedUser?->id ?? $notifUserId;
                } elseif ($notifTarget === 'CALL_CREATOR' && isset($context['call'])) {
                    $notifUserId = $context['call']->user_id ?? $notifUserId;
                } elseif (($notifTarget === 'TASK_CREATOR' || $notifTarget === 'FOLLOWUP_CREATOR') && (isset($context['task']) || isset($context['followup']))) {
                    $taskObj = $context['task'] ?? $context['followup'];
                    $notifUserId = $taskObj->creator_id ?? $notifUserId;
                } elseif (($notifTarget === 'TASK_ASSIGNEE' || $notifTarget === 'FOLLOWUP_ASSIGNEE') && (isset($context['task']) || isset($context['followup']))) {
                    $taskObj = $context['task'] ?? $context['followup'];
                    $notifUserId = $taskObj->assignee_id ?? $notifUserId;
                } elseif ($notifTarget === 'INVOICE_CREATOR' && isset($context['invoice'])) {
                    $notifUserId = $context['invoice']->created_by ?? $notifUserId;
                } elseif (in_array($notifTarget, ['RENTAL_HOST', 'PROPERTY_HOST', 'HOST_USER'], true)) {
                    if (isset($context['property_host'])) {
                        $notifUserId = $context['property_host']->user_id ?? $notifUserId;
                    } elseif (isset($context['rental_booking'])) {
                        $notifUserId = $context['rental_booking']->host?->user_id ?? $notifUserId;
                    } elseif (isset($context['property'])) {
                        $notifUserId = $context['property']->host?->user_id ?? $notifUserId;
                    }
                } elseif ($notifTarget === 'PROPERTY_AGENT' && isset($context['property'])) {
                    $notifUserId = $context['property']->agent_id ?? $context['property']->created_by ?? $notifUserId;
                } elseif ($notifTarget === 'PROPERTY_CREATOR' && isset($context['property'])) {
                    $notifUserId = $context['property']->created_by ?? $notifUserId;
                }

                $recipient = $notifUserId ? \App\Models\User::find($notifUserId) : null;

                if ($recipient && class_exists(\Modules\Workflows\Notifications\SystemNotification::class)) {
                    $title = 'گردش کار: ' . ($instance->workflow->name ?? 'اعلان سیستم');
                    $recipient->notify(new \Modules\Workflows\Notifications\SystemNotification($title, $message, $actionUrl));
                    Log::info("[Workflows] Sent system notification to User ID {$recipient->id}");
                    $result = ['status' => 'sent', 'user_id' => $recipient->id];
                } else {
                    Log::warning("[Workflows] Recipient not found or SystemNotification class does not exist. Target: {$notifTarget}, Resolved User ID: {$notifUserId}");
                    $result = ['status' => 'logged_only'];
                }
                break;

            case WorkflowAction::TYPE_SEND_SMS:
                if ($this->isModuleEnabled($deps['sms'] ?? null) && class_exists('Modules\\Sms\\Services\\SmsManager')) {
                    $to = $this->resolveTargetPhone($config, $context);
                    Log::info("[Workflows] Sending SMS to: " . ($to ?? 'NULL'));

                    if ($to) {
                        $Sms = app(\Modules\Sms\Services\SmsManager::class);
                        $params = $this->resolveSmsParams($config['params'] ?? [], $context);
                        $message = $this->renderTemplate($config['message'] ?? '', $context, $params);

                        $options = [
                            'type' => \Modules\Sms\Entities\SmsMessage::TYPE_SYSTEM,
                            'related_type' => $instance->related_type,
                            'related_id' => $instance->related_id,
                            'meta' => [
                                'workflow_id' => $instance->workflow_id,
                                'workflow_name' => $instance->workflow?->name,
                                'workflow_instance_id' => $instance->id,
                            ],
                        ];

                        if (!empty($config['offset_minutes'])) {
                            $options['scheduled_at'] = $this->calcOffsetMinutes((int) $config['offset_minutes'], $baseDate);
                        }

                        if (!empty($config['pattern_key'])) {
                            Log::info("[Workflows] Sending Pattern SMS: {$config['pattern_key']}");
                            $sms = $Sms->sendPattern($to, $config['pattern_key'], $params, $options);
                            $result = ['status' => 'pattern_sent', 'sms_id' => $sms->id, 'to' => $to];
                        } else {
                            Log::info("[Workflows] Sending Text SMS: {$message}");
                            $sms = $Sms->sendText($to, $message, $options);
                            $result = ['status' => 'text_sent', 'sms_id' => $sms->id, 'to' => $to];
                        }
                    } else {
                        Log::warning("[Workflows] SMS skipped: No phone number found.");
                        $result = ['status' => 'skipped', 'reason' => 'missing_phone'];
                    }
                } else {
                    Log::warning("[Workflows] SMS module not enabled or manager not found.");
                }
                break;



            case WorkflowAction::TYPE_CHANGE_SERVICE_STATUS:
                // تغییر وضعیت موجودیت‌های سرویس خدمات (Invoice, Order, Payment, Service)
                $entityType   = $config['entity_type'] ?? 'invoice'; // invoice | order | payment | service
                $statusName   = $config['status_name'] ?? null;
                $statusType   = $config['status_type'] ?? null; // payment | service | invoice

                if (!$statusName) {
                    Log::warning("[Workflows] CHANGE_SERVICE_STATUS: No status_name configured.");
                    $result = ['status' => 'skipped', 'reason' => 'no_status_name'];
                    break;
                }

                try {
                    if (!class_exists('Modules\\Services\\App\\Http\\Models\\Status')) {
                        Log::warning("[Workflows] Services module Status model not found.");
                        $result = ['status' => 'skipped', 'reason' => 'services_module_missing'];
                        break;
                    }

                    $StatusModel = \Modules\Services\App\Http\Models\Status::class;

                    // Find target status
                    $statusQuery = $StatusModel::where('name', $statusName);
                    if ($statusType) {
                        $statusQuery->where('type', $statusType);
                    }
                    $targetStatus = $statusQuery->first();

                    if (!$targetStatus) {
                        Log::warning("[Workflows] CHANGE_SERVICE_STATUS: Status '{$statusName}' (type: {$statusType}) not found.");
                        $result = ['status' => 'skipped', 'reason' => 'status_not_found'];
                        break;
                    }

                    if ($entityType === 'invoice' && isset($context['invoice'])) {
                        $invoiceObj = $context['invoice'];
                        $invoiceObj->status_id = $targetStatus->id;
                        $invoiceObj->save();
                        Log::info("[Workflows] Changed Invoice ID {$invoiceObj->id} status to '{$statusName}'.");
                        $result = ['status' => 'changed', 'entity' => 'invoice', 'id' => $invoiceObj->id, 'new_status' => $statusName];

                    } elseif ($entityType === 'order') {
                        // If we have direct order context
                        if (isset($context['order'])) {
                            $orderObj = $context['order'];
                            $orderObj->status_id = $targetStatus->id;
                            $orderObj->save();
                            Log::info("[Workflows] Changed Order ID {$orderObj->id} status to '{$statusName}'.");
                            $result = ['status' => 'changed', 'entity' => 'order', 'id' => $orderObj->id, 'new_status' => $statusName];
                        } elseif (isset($context['invoice']) && class_exists('Modules\\Services\\App\\Http\\Models\\Order')) {
                            // Change all orders of the invoice using Eloquent models so observers (e.g. DirectAdmin sync) fire
                            $invoice = $context['invoice'];
                            $orders = \Modules\Services\App\Http\Models\Order::where('invoice_id', $invoice->id)->get();
                            $ordersUpdated = 0;
                            foreach ($orders as $orderObj) {
                                if ((int)$orderObj->status_id !== (int)$targetStatus->id) {
                                    $orderObj->update(['status_id' => $targetStatus->id]);
                                    $ordersUpdated++;
                                }
                            }
                            Log::info("[Workflows] Changed {$ordersUpdated} Order(s) for Invoice ID {$invoice->id} status to '{$statusName}'.");
                            $result = ['status' => 'changed', 'entity' => 'orders', 'count' => $ordersUpdated, 'new_status' => $statusName];
                        } elseif (isset($context['service']) && class_exists('Modules\\Services\\App\\Http\\Models\\Order')) {
                            // Change all orders of the service using Eloquent models so observers fire
                            $service = $context['service'];
                            $orders = \Modules\Services\App\Http\Models\Order::where('service_id', $service->id)->get();
                            $ordersUpdated = 0;
                            foreach ($orders as $orderObj) {
                                if ((int)$orderObj->status_id !== (int)$targetStatus->id) {
                                    $orderObj->update(['status_id' => $targetStatus->id]);
                                    $ordersUpdated++;
                                }
                            }
                            Log::info("[Workflows] Changed {$ordersUpdated} Order(s) for Service ID {$service->id} status to '{$statusName}'.");
                            $result = ['status' => 'changed', 'entity' => 'orders', 'count' => $ordersUpdated, 'new_status' => $statusName];
                        } else {
                            Log::warning("[Workflows] CHANGE_SERVICE_STATUS: No order/invoice/service context found.");
                            $result = ['status' => 'skipped', 'reason' => 'no_order_context'];
                        }

                    } elseif ($entityType === 'payment') {
                        if (isset($context['payment'])) {
                            $paymentObj = $context['payment'];
                            // Payment uses 'status' string field not status_id
                            $paymentObj->status = strtolower(str_replace(' ', '_', $statusName));
                            $paymentObj->save();
                            Log::info("[Workflows] Changed Payment ID {$paymentObj->id} status to '{$statusName}'.");
                            $result = ['status' => 'changed', 'entity' => 'payment', 'id' => $paymentObj->id, 'new_status' => $statusName];
                        } elseif (isset($context['invoice']) && class_exists('Modules\\Services\\App\\Http\\Models\\Payment')) {
                            // Change all non-canceled payments of the invoice
                            $invoice = $context['invoice'];
                            $paymentsUpdated = \Modules\Services\App\Http\Models\Payment::where('invoice_id', $invoice->id)
                                ->where('status', '!=', 'canceled')
                                ->update(['status' => strtolower(str_replace(' ', '_', $statusName))]);
                            Log::info("[Workflows] Changed {$paymentsUpdated} Payment(s) for Invoice ID {$invoice->id} status to '{$statusName}'.");
                            $result = ['status' => 'changed', 'entity' => 'payments', 'count' => $paymentsUpdated, 'new_status' => $statusName];
                        } else {
                            Log::warning("[Workflows] CHANGE_SERVICE_STATUS: No payment/invoice context found.");
                            $result = ['status' => 'skipped', 'reason' => 'no_payment_context'];
                        }
                    } elseif ($entityType === 'service') {
                        if (isset($context['service'])) {
                            $serviceObj = $context['service'];
                            $serviceObj->status_id = $targetStatus->id;
                            $serviceObj->save();
                            Log::info("[Workflows] Changed Service ID {$serviceObj->id} status to '{$statusName}'.");
                            $result = ['status' => 'changed', 'entity' => 'service', 'id' => $serviceObj->id, 'new_status' => $statusName];
                        } elseif (isset($context['invoice']) && class_exists('Modules\\Services\\App\\Http\\Models\\Service')) {
                            $invoice = $context['invoice'];
                            if ($invoice->service_id) {
                                \Modules\Services\App\Http\Models\Service::where('id', $invoice->service_id)
                                    ->update(['status_id' => $targetStatus->id]);
                                Log::info("[Workflows] Changed Service ID {$invoice->service_id} for Invoice ID {$invoice->id} status to '{$statusName}'.");
                                $result = ['status' => 'changed', 'entity' => 'service', 'id' => $invoice->service_id, 'new_status' => $statusName];
                            } else {
                                Log::warning("[Workflows] CHANGE_SERVICE_STATUS: Invoice {$invoice->id} has no service_id.");
                                $result = ['status' => 'skipped', 'reason' => 'no_service_linked'];
                            }
                        } else {
                            Log::warning("[Workflows] CHANGE_SERVICE_STATUS: No service/invoice context found.");
                            $result = ['status' => 'skipped', 'reason' => 'no_service_context'];
                        }
                    } else {
                        Log::warning("[Workflows] CHANGE_SERVICE_STATUS: Unknown entity_type '{$entityType}'.");
                        $result = ['status' => 'skipped', 'reason' => 'unknown_entity_type'];
                    }
                } catch (\Throwable $e) {
                    Log::error("[Workflows] CHANGE_SERVICE_STATUS failed: " . $e->getMessage());
                    $result = ['status' => 'error', 'message' => $e->getMessage()];
                }
                break;

            case WorkflowAction::TYPE_CREATE_INVOICE:
                if ($this->isModuleEnabled($deps['services'] ?? 'Services') && class_exists('Modules\\Services\\App\\Http\\Models\\Invoice')) {
                    if (isset($context['order'])) {
                        $order = $context['order'];
                        
                        try {
                            // Calculate renewal price using model accessor if available, or fallback
                            $invoiceTotal = (int)($order->calculated_renewal_price ?? ($order->renewal_price ?: $order->total_amount));
                            $dueDateOffset = (int)($config['due_date_offset'] ?? 0);
                            $dueDate = $dueDateOffset > 0 ? now()->addDays($dueDateOffset) : $order->renewal_date;

                            // Calculate next renewal date
                            $nextRenewalDate = method_exists($order, 'calculateNextRenewalDate') ? $order->calculateNextRenewalDate() : null;

                            // Billing cycle labels in Persian
                            $billingCycleLabels = [
                                'monthly' => 'ماهانه',
                                'quarterly' => 'فصلی',
                                'semi_annual' => 'شش ماهه',
                                'annual' => 'سالانه',
                                'biennial' => 'دو ساله',
                                'triennial' => 'سه ساله',
                            ];
                            $cycleLabel = $billingCycleLabels[$order->billing_cycle] ?? ($order->billing_cycle ?: 'دوره‌ای');

                            // Pending status for invoice
                            $pendingStatus = null;
                            if (class_exists('Modules\\Services\\App\\Http\\Models\\Status')) {
                                $pendingStatus = \Modules\Services\App\Http\Models\Status::where('type', 'payment')->where('name', 'در انتظار پرداخت')->first()
                                    ?? \Modules\Services\App\Http\Models\Status::where('type', 'invoice')->where('name', 'در انتظار پرداخت')->first()
                                    ?? \Modules\Services\App\Http\Models\Status::where('type', 'payment')->first();
                            }

                            // Currency
                            $currency = 'toman';
                            if (class_exists('Modules\\Settings\\Entities\\Setting')) {
                                $currency = \Modules\Settings\Entities\Setting::where('key', 'currency')->value('value')
                                    ?? \Modules\Settings\Entities\Setting::where('key', 'payment_currency')->value('value')
                                    ?? $order->invoice?->currency
                                    ?? 'toman';
                            }

                            $serviceName = $order->service?->name ?? $order->notes ?? 'سرویس خدمات';
                            $clientName = $order->client_name ?: ($order->customer?->full_name ?: '—');
                            $clientPhone = $order->client_phone ?: $order->customer?->phone;
                            $clientEmail = $order->client_email ?: $order->customer?->email;

                            $invoiceData = [
                                'customer_id' => $order->customer_id,
                                'service_id' => $order->service_id,
                                'project_id' => $order->project_id ?? null,
                                'status_id' => $pendingStatus?->id ?? $order->status_id,
                                'client_name' => $clientName,
                                'client_phone' => $clientPhone,
                                'client_email' => $clientEmail,
                                'issue_date' => now(),
                                'due_date' => $dueDate,
                                'subtotal' => $invoiceTotal,
                                'total' => $invoiceTotal,
                                'tax_amount' => 0,
                                'tax_percent' => 0,
                                'discount_amount' => 0,
                                'paid_amount' => 0,
                                'currency' => $currency,
                                'created_by' => Auth::id() ?: 1,
                                'notes' => 'فاکتور تمدید دوره‌ای برای سفارش ' . ($order->order_number ?? '') . ' (' . $serviceName . ') - صدور خودکار گردش کار',
                                'meta' => [
                                    'is_renewal' => true,
                                    'created_by_workflow' => true,
                                    'source_order_id' => $order->id,
                                    'source_invoice_id' => $order->invoice_id,
                                    'billing_period' => $order->billing_cycle,
                                    'next_renewal_date' => $nextRenewalDate,
                                ],
                            ];

                            $invoice = \Modules\Services\App\Http\Models\Invoice::create($invoiceData);
                            
                            // Create invoice item
                            if (class_exists('Modules\\Services\\App\\Http\\Models\\InvoiceItem')) {
                                \Modules\Services\App\Http\Models\InvoiceItem::create([
                                    'invoice_id' => $invoice->id,
                                    'service_id' => $order->service_id,
                                    'custom_service_name' => $serviceName,
                                    'description' => 'تمدید دوره سرویس (' . $cycleLabel . ')',
                                    'unit' => 'عدد',
                                    'quantity' => 1,
                                    'unit_price' => $invoiceTotal,
                                    'total' => $invoiceTotal,
                                    'discount' => 0,
                                    'tax_percent' => 0,
                                    'tax_amount' => 0,
                                    'meta' => [
                                        'billing_period' => $order->billing_cycle,
                                        'is_renewal_item' => true,
                                    ],
                                ]);
                            }

                            // Save invoice creation log (renewal_date is advanced only upon payment)
                            Log::info("[Workflows] Created Invoice ID {$invoice->id} for Order ID {$order->id} with total {$invoiceTotal} (next renewal date saved in invoice meta: {$nextRenewalDate})");
                            
                            // Check and auto-merge concurrent invoices if enabled
                            $finalInvoiceId = $invoice->id;
                            if (class_exists(\Modules\Services\App\Services\InvoiceMergeService::class)) {
                                try {
                                    $mergedInvoice = app(\Modules\Services\App\Services\InvoiceMergeService::class)->checkAndAutoMergeConcurrentInvoices($invoice);
                                    if ($mergedInvoice) {
                                        $finalInvoiceId = $mergedInvoice->id;
                                        Log::info("[Workflows][AutoMerge] Invoice ID {$invoice->id} was automatically merged into Invoice ID {$finalInvoiceId}");
                                    }
                                } catch (\Throwable $e) {
                                    Log::error("[Workflows][AutoMerge] Failed during auto-merge check: " . $e->getMessage());
                                }
                            }

                            if (class_exists(\Modules\Workflows\Services\WorkflowEngine::class)) {
                                app(\Modules\Workflows\Services\WorkflowEngine::class)->start('invoice_created', 'INVOICE', $finalInvoiceId, []);
                            }
                            
                            $result = ['status' => 'created', 'invoice_id' => $finalInvoiceId];
                        } catch (\Throwable $e) {
                            Log::error("[Workflows] Invoice creation failed: " . $e->getMessage());
                            $result = ['status' => 'error', 'message' => $e->getMessage()];
                        }
                    } else {
                        Log::warning("[Workflows] CREATE_INVOICE skipped: No order context found.");
                        $result = ['status' => 'skipped', 'reason' => 'no_order_context'];
                    }
                }
                break;
        }

        return $result;
    }

    protected function isModuleEnabled(?string $moduleName): bool
    {
        if (!$moduleName) return false;
        if (class_exists('Nwidart\\Modules\\Facades\\Module')) {
            return \Nwidart\Modules\Facades\Module::has($moduleName) && \Nwidart\Modules\Facades\Module::isEnabled($moduleName);
        }
        return true;
    }

    protected function isPropertiesActive(): bool
    {
        return $this->isModuleEnabled('Properties') && Schema::hasTable('properties');
    }

    protected function shortRoute(string $routeName, array $params = []): string
    {
        if (!Route::has($routeName)) {
            return '#';
        }
        return \Modules\Workflows\Entities\WorkflowShortLink::shorten(route($routeName, $params));
    }

    protected function calcOffsetDate(int $days, $base)
    {
        $base = $base ? \Illuminate\Support\Carbon::parse($base) : now();
        return $days ? $base->copy()->addDays($days) : $base;
    }

    protected function calcOffsetMinutes(int $minutes, $base)
    {
        $base = $base ? \Illuminate\Support\Carbon::parse($base) : now();
        return $minutes ? $base->copy()->addMinutes($minutes) : $base;
    }

    public static function translatePaymentStatus(?string $status): string
    {
        if (empty($status)) {
            return '';
        }

        $statusMap = [
            'pending'   => 'در انتظار تایید',
            'paid'      => 'پرداخت شده',
            'canceled'  => 'لغو شده',
            'cancelled' => 'لغو شده',
            'failed'    => 'ناموفق',
            'rejected'  => 'رد شده',
            'refunded'  => 'مسترد شده',
            'completed' => 'تکمیل شده',
        ];

        $clean = strtolower(trim((string)$status));
        return $statusMap[$clean] ?? (string)$status;
    }

    public static function formatCurrencyValue($amount, ?string $currencyLabel = null): string
    {
        if (!is_numeric($amount)) {
            return (string)$amount;
        }

        if (empty($currencyLabel)) {
            $currencyLabel = 'تومان';
            if (class_exists(\Modules\Settings\Entities\Setting::class)) {
                $currSetting = strtolower(\Modules\Settings\Entities\Setting::where('key', 'currency')->value('value')
                    ?? \Modules\Settings\Entities\Setting::where('key', 'payment_currency')->value('value')
                    ?? 'rial');
                $currencyLabel = in_array($currSetting, ['rial', 'irr', 'ریال']) ? 'ریال' : 'تومان';
            }
        }

        return number_format((float)$amount) . ' ' . $currencyLabel;
    }

    public function buildContextData(WorkflowInstance $instance, array $payload = []): array
    {
        $data = ['tokens' => []];

        // Merge payload into tokens
        if (!empty($payload)) {
            $data['tokens'] = array_merge($data['tokens'], $payload);
            if (isset($data['tokens']['payment_status'])) {
                $data['tokens']['payment_status'] = self::translatePaymentStatus($data['tokens']['payment_status']);
            }
        }

        if ($instance->related_type === 'APPOINTMENT' && file_exists(base_path('Modules/Booking/Entities/Appointment.php')) && class_exists('Modules\\Booking\\Entities\\Appointment')) {
            $appt = \Modules\Booking\Entities\Appointment::query()
                ->with(['client', 'service', 'provider', 'payments'])
                ->find($instance->related_id);

            if ($appt) {
                $scheduleTz = config('booking.timezones.display_default', 'Asia/Tehran');
                $dateJalali = $appt->start_at_utc ? Jalalian::fromDateTime($appt->start_at_utc->copy()->timezone($scheduleTz)) : null;

                // Resolve valid payment link (prioritize client appointment details page as requested by user)
                $paymentLink = '#';
                if (Route::has('client.appointments.show')) {
                    $paymentLink = route('client.appointments.show', ['appointment' => $appt->id]);
                } elseif (Route::has('booking.public.result')) {
                    $paymentLink = route('booking.public.result', ['appointment' => $appt->id]);
                } elseif (Route::has('user.booking.appointments.show')) {
                    $paymentLink = route('user.booking.appointments.show', ['appointment' => $appt->id]);
                } else {
                    $paymentLink = url('/clients/appointments/' . $appt->id);
                }

                // Resolve currency settings from BookingSetting
                $currencyUnit = 'IRR';
                $currencyLabel = 'ریال';
                if (file_exists(base_path('Modules/Booking/Entities/BookingSetting.php')) && class_exists('Modules\\Booking\\Entities\\BookingSetting')) {
                    try {
                        $bs = \Modules\Booking\Entities\BookingSetting::current();
                        $currencyUnit = $bs->currency_unit ?? 'IRR';
                        $currencyLabel = $currencyUnit === 'IRT' ? 'تومان' : 'ریال';
                    } catch (\Throwable $e) {
                        $currencyUnit = config('booking.defaults.currency_unit', 'IRR');
                        $currencyLabel = $currencyUnit === 'IRT' ? 'تومان' : 'ریال';
                    }
                }

                // Resolve pending payment amount if exists, or service price
                $pendingPayment = $appt->payments 
                    ? $appt->payments->first(fn($p) => strtoupper((string)$p->status) === 'PENDING')
                    : null;

                if ($pendingPayment) {
                    $rawAmountInDb = (float)$pendingPayment->amount;
                    $rawAmount = ($currencyUnit === 'IRT') ? ($rawAmountInDb / 10) : $rawAmountInDb;
                } else {
                    $priceInDb = $appt->service ? (float)($appt->service->discount_price ?? $appt->service->base_price ?? 0) : 0;
                    $rawAmount = $priceInDb;
                }

                $formattedAmount = number_format($rawAmount) . ' ' . $currencyLabel;

                $firstPayment = $pendingPayment ?? ($appt->payments ? $appt->payments->first() : null);
                $bookingPaymentId = $firstPayment ? $firstPayment->id : $appt->id;

                $dayName = $dateJalali?->format('l');
                $dayMonth = $dateJalali?->format('j F');
                $dateHuman = $dateJalali ? $dateJalali->format('l j F') : null;
                $dateFull = $dateJalali ? $dateJalali->format('l j F Y') : null;

                $data['appointment'] = $appt;
                $data['tokens'] = array_merge($data['tokens'], [
                    'appointment_id' => $appt->id,
                    'booking_id' => $appt->id,
                    'appointment_details_id' => $appt->id,
                    'appointment_payment_id' => $bookingPaymentId,
                    'client_name' => $appt->client?->full_name,
                    'patient_name' => $appt->client?->full_name,
                    'client_phone' => $appt->client?->phone,
                    'service_name' => $appt->service?->name,
                    'provider_name' => $appt->provider?->name,
                    'appointment_date_jalali' => $dateJalali?->format('Y/m/d'),
                    'booking_date_jalali' => $dateJalali?->format('Y/m/d'),
                    'appointment_time_jalali' => $dateJalali?->format('H:i'),
                    'booking_time_jalali' => $dateJalali?->format('H:i'),
                    'appointment_datetime_jalali' => $dateJalali?->format('Y/m/d H:i'),
                    'booking_datetime_jalali' => $dateJalali?->format('Y/m/d H:i'),
                    'appointment_day_name' => $dayName,
                    'appointment_day_of_week' => $dayName,
                    'booking_day_name' => $dayName,
                    'booking_day_of_week' => $dayName,
                    'appointment_day_month_jalali' => $dayMonth,
                    'booking_day_month_jalali' => $dayMonth,
                    'appointment_date_human_jalali' => $dateHuman,
                    'booking_date_human_jalali' => $dateHuman,
                    'appointment_date_full_jalali' => $dateFull,
                    'booking_date_full_jalali' => $dateFull,
                    'amount' => $formattedAmount,
                    'payable_amount' => $formattedAmount,
                    'raw_amount' => $rawAmount,
                    'payment_link' => $paymentLink,
                    'online_payment_url' => $paymentLink,
                ]);
            }
        }

        // Handle STATEMENT context
        if ($instance->related_type === 'STATEMENT' && file_exists(base_path('Modules/Booking/Entities/BookingStatement.php')) && class_exists('Modules\\Booking\\Entities\\BookingStatement')) {
            $statement = \Modules\Booking\Entities\BookingStatement::with(['provider', 'user'])->find($instance->related_id);

            if ($statement) {
                $data['statement'] = $statement;

                // Convert dates to Jalali for tokens
                $startDateJalali = Jalalian::fromCarbon(\Carbon\Carbon::parse($statement->start_date))->format('Y/m/d');
                $endDateJalali = Jalalian::fromCarbon(\Carbon\Carbon::parse($statement->end_date))->format('Y/m/d');

                $data['tokens'] = array_merge($data['tokens'], [
                    'statement_id' => $statement->id,
                    'provider_name' => $statement->provider?->name,
                    'provider_phone' => $statement->provider?->mobile ?? $statement->provider?->phone,
                    'start_date' => $startDateJalali,
                    'end_date' => $endDateJalali,
                    'status' => $statement->status,
                    'first_appointment_time' => $statement->first_appointment_time,
                    'last_appointment_time' => $statement->last_appointment_time,
                    'notes' => $statement->notes,
                ]);
            }
        }

        // Handle TREATMENT_PLAN context
        if ($instance->related_type === 'TREATMENT_PLAN' && file_exists(base_path('Modules/Booking/App/Models/TreatmentPlan.php')) && class_exists('Modules\\Booking\\App\\Models\\TreatmentPlan')) {
            $plan = \Modules\Booking\App\Models\TreatmentPlan::with(['client', 'patient', 'user'])->find($instance->related_id);
            if ($plan) {
                $data['treatment_plan'] = $plan;

                $assignedUsers = $plan->assigned_users ?? [];
                $assignedUserModels = [];
                $assignedByRole = [];
                
                $cureAssignableRoles = [];
                if (file_exists(base_path('Modules/Booking/Entities/BookingSetting.php')) && class_exists('Modules\\Booking\\Entities\\BookingSetting')) {
                    try {
                        $cureAssignableRoles = \Modules\Booking\Entities\BookingSetting::current()?->cure_assignable_roles ?? [];
                    } catch (\Throwable $e) {}
                }
                
                foreach ($assignedUsers as $assignment) {
                    $userId = $assignment['user_id'] ?? null;
                    $roleId = $assignment['role_id'] ?? null;
                    if (!$userId) continue;
                    
                    $userModel = \App\Models\User::find($userId);
                    if (!$userModel) continue;
                    
                    $assignedUserModels[$roleId][] = $userModel;
                    $assignedByRole[$roleId][] = [
                        'user_id' => $userId,
                        'name' => $userModel->name,
                        'phone' => $userModel->phone ?? $userModel->mobile,
                        'email' => $userModel->email,
                    ];
                }
                
                $data['assigned_users_by_role'] = $assignedByRole;
                $data['assigned_user_models'] = $assignedUserModels;

                $toothContext = $payload['tooth_context'] ?? $instance->tooth_context ?? null;
                $itemContext = $payload['item_context'] ?? $instance->item_context ?? null;
                if (is_string($itemContext)) {
                    $itemContext = json_decode($itemContext, true);
                }

                $data['tokens'] = array_merge([
                    'plan_id' => $plan->id,
                    'patient_name' => $plan->patient_name ?? $plan->client?->full_name,
                    'status' => $plan->status,
                    'status_label' => $plan->status_label,
                    'notes' => $plan->notes,
                    'total' => $plan->total,
                    'final_payable' => $plan->final_payable,
                    'currency' => $plan->currency ?? 'تومان',
                    'client_phone' => $plan->client?->phone ?? $plan->client?->mobile,
                    'creator_name' => $plan->user?->name,
                    'creator_phone' => $plan->user?->phone ?? $plan->user?->mobile,
                    'tooth' => $toothContext,
                    'item_service_name' => $itemContext['service_name'] ?? null,
                    'item_price' => $itemContext['price'] ?? null,
                    'item_tooth' => $itemContext['tooth'] ?? $itemContext['tooth_id'] ?? null,
                ], $this->buildRoleTokens($assignedByRole, $cureAssignableRoles), $data['tokens']);
            }
        }

        // Handle CLIENT_CALL context
        if ($instance->related_type === 'CLIENT_CALL' && class_exists(\Modules\ClientCalls\Entities\ClientCall::class)) {
            $call = \Modules\ClientCalls\Entities\ClientCall::with(['client', 'user'])->find($instance->related_id);
            if ($call) {
                $data['call'] = $call;
                if ($call->client) {
                    $data['client'] = $call->client;
                }
                
                $callTokens = [
                    'call_id' => $call->id,
                    'call_date' => $call->call_date?->format('Y-m-d') ?? '',
                    'call_time' => $call->call_time?->format('H:i') ?? '',
                    'call_reason' => $call->reason ?? '',
                    'call_result' => $call->result ?? '',
                    'call_status' => $call->status ?? '',
                    'call_direction' => $call->direction === 'inbound' ? 'ورودی' : 'خروجی',
                    'call_duration' => $call->duration_seconds ?? 0,
                    'call_notes' => $call->notes ?? '',
                    'call_next_action' => $call->next_action ?? '',
                    'call_next_action_date' => $call->next_action_date?->format('Y-m-d') ?? '',
                    'call_phone' => $call->contact_phone ?? '',
                ];
                
                $data['tokens'] = array_merge($data['tokens'], $callTokens);
            }
        }

        // Handle RENTAL_BOOKING context
        if ($instance->related_type === 'RENTAL_BOOKING' && $this->isPropertiesActive() && class_exists(\Modules\Properties\Entities\PropertyRentalBooking::class)) {
            $booking = \Modules\Properties\Entities\PropertyRentalBooking::with(['property', 'host.user', 'client'])->find($instance->related_id);
            if ($booking) {
                $data['rental_booking'] = $booking;
                if ($booking->client) {
                    $data['client'] = $booking->client;
                }

                $currencyLabel = 'تومان';
                $propertyTitle = $booking->property?->title ?? '';
                $propertyCode  = $booking->property?->code ?? '';
                $propertyCity  = $booking->property?->city ?? '';
                $propertyAddr  = $booking->property?->address ?? '';

                $hostName = $booking->host?->display_name ?? $booking->host?->user?->name ?? 'میزبان';
                $hostPhone = $booking->host?->phone ?? $booking->host?->user?->phone ?? $booking->host?->user?->mobile ?? '';

                $guestName = $booking->guest_full_name ?? $booking->client?->full_name ?? 'مهمان';
                $guestPhone = $booking->guest_phone ?? $booking->client?->phone ?? '';

                $remainingAmount = max(0, (float)$booking->grand_total - (float)$booking->paid_amount);

                $checkInDateObj = $booking->check_in_date ? \Carbon\Carbon::parse($booking->check_in_date) : null;
                $checkOutDateObj = $booking->check_out_date ? \Carbon\Carbon::parse($booking->check_out_date) : null;
                $checkInJalaliObj = $checkInDateObj ? \Morilog\Jalali\Jalalian::fromCarbon($checkInDateObj) : null;
                $checkOutJalaliObj = $checkOutDateObj ? \Morilog\Jalali\Jalalian::fromCarbon($checkOutDateObj) : null;

                $bankReceipt = is_array($booking->meta) ? ($booking->meta['bank_receipt'] ?? []) : [];
                $rawReceiptStatus = $bankReceipt['status'] ?? null;
                $receiptStatusLabel = match ($rawReceiptStatus) {
                    'pending_review' => 'در انتظار بررسی و تأیید',
                    'approved'       => 'تأیید شده',
                    'rejected'       => 'رد شده',
                    default          => 'ثبت نشده',
                };

                $rawPayMethod = $payload['payment_method'] ?? $booking->payment_method ?? '';
                $payMethodLabel = match ($rawPayMethod) {
                    'online'      => 'پرداخت آنلاین بانکی',
                    'zarinpal'    => 'درگاه آنلاین زرین‌پال',
                    'zibal'       => 'درگاه آنلاین زیبال',
                    'behpardakht' => 'درگاه آنلاین بهپرداخت ملت',
                    'sep', 'saman'=> 'درگاه آنلاین سامان (سپ)',
                    'transfer'    => 'کارت به کارت / انتقال بانکی',
                    'cash'        => 'پرداخت نقدی',
                    'pos'         => 'کارت‌خوان (POS)',
                    'wallet'      => 'کیف پول',
                    ''            => 'تعیین نشده',
                    default       => $rawPayMethod,
                };

                $rentalTokens = [
                    'booking_code'        => $booking->booking_code,
                    'booking_id'          => $booking->id,
                    'property_title'      => $propertyTitle,
                    'property_code'       => $propertyCode,
                    'property_city'       => $propertyCity,
                    'property_address'    => $propertyAddr,
                    'guest_name'          => $guestName,
                    'guest_phone'         => $guestPhone,
                    'guest_national_code' => $booking->guest_national_code ?? '',
                    'host_name'           => $hostName,
                    'host_phone'          => $hostPhone,
                    'check_in_jalali'     => $booking->check_in_jalali ?? ($checkInJalaliObj?->format('Y/m/d') ?? ''),
                    'check_in_day_name'   => $checkInJalaliObj?->format('l') ?? '',
                    'check_in_date_human_jalali' => $checkInJalaliObj ? $checkInJalaliObj->format('l j F') : '',
                    'check_out_jalali'    => $booking->check_out_jalali ?? ($checkOutJalaliObj?->format('Y/m/d') ?? ''),
                    'check_out_day_name'  => $checkOutJalaliObj?->format('l') ?? '',
                    'check_out_date_human_jalali' => $checkOutJalaliObj ? $checkOutJalaliObj->format('l j F') : '',
                    'nights_count'        => $booking->nights_count,
                    'guests_count'        => $booking->guests_count,
                    'extra_guests_count'  => $booking->extra_guests_count ?? 0,
                    'grand_total'         => self::formatCurrencyValue($booking->grand_total, $currencyLabel),
                    'grand_total_raw'     => $booking->grand_total,
                    'prepayment_amount'   => self::formatCurrencyValue($booking->prepayment_amount, $currencyLabel),
                    'paid_amount'         => self::formatCurrencyValue($booking->paid_amount, $currencyLabel),
                    'remaining_amount'    => self::formatCurrencyValue($remainingAmount, $currencyLabel),
                    'currency'            => $currencyLabel,
                    'booking_status'      => \Modules\Properties\Entities\PropertyRentalBooking::getStatusesList()[$booking->status] ?? ($booking->status_label ?? $booking->status),
                    'payment_status'      => \Modules\Properties\Entities\PropertyRentalBooking::getPaymentStatusesList()[$booking->payment_status] ?? ($booking->payment_status_label ?? $booking->payment_status),
                    'payment_method'      => $payMethodLabel,
                    'transaction_id'      => $payload['transaction_id'] ?? $booking->transaction_id ?? '',
                    'receipt_status'      => $receiptStatusLabel,
                    'receipt_tracking_code'    => $payload['tracking_code'] ?? ($bankReceipt['tracking_code'] ?? ''),
                    'receipt_payment_date'     => $payload['payment_date'] ?? ($bankReceipt['payment_date'] ?? ''),
                    'receipt_rejection_reason' => $payload['reason'] ?? ($bankReceipt['rejection_reason'] ?? ''),
                    'cancellation_reason'      => $payload['reason'] ?? ($booking->cancellation_reason ?? ''),
                    'payment_deadline'    => $booking->payment_deadline_at ? \Morilog\Jalali\Jalalian::fromCarbon($booking->payment_deadline_at)->format('Y/m/d H:i') : '',
                    'voucher_link'        => $this->shortRoute('client.portal.rental-bookings.show', [$booking->id]),
                    'guest_payment_link'  => $this->shortRoute('client.portal.rental-bookings.show', [$booking->id]),
                    'guest_booking_link'  => $this->shortRoute('client.portal.rental-bookings.show', [$booking->id]),
                    'guest_print_link'    => $this->shortRoute('client.portal.rental-bookings.print', [$booking->id]),
                    'host_booking_link'   => $this->shortRoute('user.properties.bookings.show', [$booking->id]),
                    'panel_payment_review_link' => $this->shortRoute('user.properties.bookings.show', [$booking->id]),
                    'host_bookings_list_link' => $this->shortRoute('user.properties.hosts.bookings.index'),
                    'property_public_link'    => $booking->property?->slug ? $this->shortRoute('properties.show', [$booking->property->slug]) : '#',
                    // Standard tokens compatibility
                    'client_name'         => $guestName,
                    'client_phone'        => $guestPhone,
                ];

                $data['tokens'] = array_merge($data['tokens'], $rentalTokens);
            }
        }

        // Handle PROPERTY context
        if ($instance->related_type === 'PROPERTY' && $this->isPropertiesActive() && class_exists(\Modules\Properties\Entities\Property::class)) {
            $property = \Modules\Properties\Entities\Property::with(['owner', 'agent', 'host.user', 'status'])->find($instance->related_id);
            if ($property) {
                $data['property'] = $property;
                $currencyLabel = class_exists(\Modules\Properties\Entities\PropertySetting::class)
                    ? \Modules\Properties\Entities\PropertySetting::getCurrencyLabel()
                    : 'تومان';
                $ownerName = $property->owner ? trim(($property->owner->first_name ?? '') . ' ' . ($property->owner->last_name ?? '')) : '';
                $hostName = $property->host?->display_name ?? $property->host?->user?->name ?? '';
                $hostPhone = $property->host?->phone ?? $property->host?->user?->mobile ?? $property->host?->user?->phone ?? '';
                $agentName = $property->agent?->name ?? '';
                $agentPhone = $property->agent?->mobile ?? $property->agent?->phone ?? '';

                $propertyTypeLabels = [
                    'villa'      => 'ویلا',
                    'apartment'  => 'آپارتمان و سوئیت',
                    'cottage'    => 'کلبه و اقامتگاه چوبی',
                    'ecolodge'   => 'بوم‌گردی و سنتی',
                    'house'      => 'خانه ویلایی',
                    'land'       => 'زمین',
                    'commercial' => 'تجاری',
                    'office'     => 'اداری',
                    'garden'     => 'باغ',
                ];
                if (defined(\Modules\Properties\Entities\Property::class . '::DEFAULT_RENTAL_PROPERTY_TYPES')) {
                    foreach (\Modules\Properties\Entities\Property::DEFAULT_RENTAL_PROPERTY_TYPES as $ptKey => $ptInfo) {
                        if (!empty($ptInfo['label'])) {
                            $propertyTypeLabels[$ptKey] = $ptInfo['label'];
                        }
                    }
                }

                $listingTypeLabels = [
                    'daily_rental' => 'اجاره روزانه',
                    'sale'         => 'فروش',
                    'rent'         => 'رهن و اجاره',
                    'presale'      => 'پیش‌فروش',
                    'exchange'     => 'معاوضه',
                ];

                $approvalStatusLabels = [
                    'pending_review' => 'در انتظار بررسی و تأیید',
                    'approved'       => 'تأیید و منتشر شده',
                    'rejected'       => 'رد شده',
                ];

                $propertyTokens = [
                    'property_id'          => $property->id,
                    'property_code'        => $property->code ?? '',
                    'property_title'       => $property->title ?? '',
                    'property_type'        => $propertyTypeLabels[$property->property_type] ?? ($property->property_type ?? ''),
                    'listing_type'         => $listingTypeLabels[$property->listing_type] ?? ($property->listing_type ?? ''),
                    'property_city'        => $property->city ?? '',
                    'property_address'     => $property->address ?? '',
                    'property_price'       => self::formatCurrencyValue($property->price ?? 0, $currencyLabel),
                    'property_status'      => $property->status?->name ?? '',
                    'approval_status'      => $approvalStatusLabels[$property->approval_status] ?? ($property->approval_status ?? ''),
                    'rejection_reason'     => $payload['rejection_reason'] ?? $property->rejection_reason ?? '',
                    'owner_name'           => $ownerName,
                    'owner_phone'          => $property->owner?->phone ?? '',
                    'agent_name'           => $agentName,
                    'agent_phone'          => $agentPhone,
                    'host_name'            => $hostName,
                    'host_phone'           => $hostPhone,
                    'property_public_link' => $property->slug ? $this->shortRoute('properties.show', [$property->slug]) : '#',
                    'property_panel_link'  => $this->shortRoute('user.properties.edit', [$property->id]),
                ];
                $data['tokens'] = array_merge($data['tokens'], $propertyTokens);
            }
        }

        // Handle PROPERTY_HOST context
        if ($instance->related_type === 'PROPERTY_HOST' && $this->isPropertiesActive() && class_exists(\Modules\Properties\Entities\PropertyHost::class)) {
            $host = \Modules\Properties\Entities\PropertyHost::with(['user', 'owner'])->find($instance->related_id);
            if ($host) {
                $data['property_host'] = $host;
                $hostPhone = $host->phone ?? $host->user?->mobile ?? $host->user?->phone ?? '';
                $hostStatusLabels = [
                    'pending'   => 'در انتظار تأیید',
                    'active'    => 'فعال',
                    'suspended' => 'تعلیق / رد شده',
                ];
                $kycStatusLabels = [
                    'not_submitted' => 'ارسال نشده',
                    'pending'       => 'در انتظار بررسی مدارک',
                    'approved'      => 'تأیید شده',
                    'rejected'      => 'رد شده',
                ];
                $hostTokens = [
                    'host_id'                 => $host->id,
                    'host_name'               => $host->display_name ?? $host->user?->name ?? 'میزبان',
                    'host_phone'              => $hostPhone,
                    'host_status'             => $hostStatusLabels[$host->status] ?? ($host->status ?? ''),
                    'kyc_status'              => $kycStatusLabels[$host->kyc_status] ?? ($host->kyc_status ?? ''),
                    'kyc_rejection_reason'    => $payload['reason'] ?? $host->kyc_rejection_reason ?? '',
                    'host_commission_rate'    => $host->effective_commission_rate ?? '',
                    'host_dashboard_link'     => $this->shortRoute('user.properties.hosts.dashboard'),
                    'host_profile_link'       => $this->shortRoute('user.properties.hosts.profile'),
                    'host_bookings_list_link' => $this->shortRoute('user.properties.hosts.bookings.index'),
                    'host_admin_link'         => $this->shortRoute('user.properties.hosts.admin.index'),
                ];
                $data['tokens'] = array_merge($data['tokens'], $hostTokens);
            }
        }

        // Handle TASK / FOLLOW_UP context
        if (($instance->related_type === 'TASK' || $instance->related_type === 'FOLLOW_UP') && class_exists(\Modules\Tasks\Entities\Task::class)) {
            $task = \Modules\Tasks\Entities\Task::find($instance->related_id);
            if ($task) {
                $taskTypeKey = $instance->related_type === 'FOLLOW_UP' ? 'followup' : 'task';
                $data[$taskTypeKey] = $task;
                
                if ($task->related_type === 'CLIENT' && class_exists(\Modules\Clients\Entities\Client::class)) {
                    $client = \Modules\Clients\Entities\Client::with(['creator', 'status'])->find($task->related_id);
                    if ($client) {
                        $data['client'] = $client;
                    }
                }
                
                $assigneeName = $task->assignee_id ? (\App\Models\User::find($task->assignee_id)?->name ?? '') : '';
                $assigneePhone = $task->assignee_id ? (\App\Models\User::find($task->assignee_id)?->phone ?? '') : '';
                
                $taskTokens = [
                    "{$taskTypeKey}_id" => $task->id,
                    "{$taskTypeKey}_title" => $task->title ?? '',
                    "{$taskTypeKey}_description" => $task->description ?? '',
                    "{$taskTypeKey}_type" => $task->task_type ?? '',
                    "{$taskTypeKey}_status" => $task->status ?? '',
                    "{$taskTypeKey}_priority" => $task->priority ?? '',
                    "{$taskTypeKey}_due_at" => $task->due_at?->format('Y-m-d H:i') ?? '',
                    "{$taskTypeKey}_completed_at" => $task->completed_at?->format('Y-m-d H:i') ?? '',
                    "{$taskTypeKey}_assignee_name" => $assigneeName,
                    "{$taskTypeKey}_assignee_phone" => $assigneePhone,
                    "{$taskTypeKey}_creator_name" => $task->creator_id ? (\App\Models\User::find($task->creator_id)?->name ?? '') : '',
                ];
                
                $data['tokens'] = array_merge($data['tokens'], $taskTokens);
            }
        }

        // Handle CLIENT context
        if (isset($data['client']) || ($instance->related_type === 'CLIENT' && class_exists('Modules\\Clients\\Entities\\Client'))) {
            $client = $data['client'] ?? \Modules\Clients\Entities\Client::with(['creator', 'status'])->find($instance->related_id);
            if ($client) {
                $data['client'] = $client;
                
                $clientTokens = [
                    'client_id'                  => $client->id,
                    'client_name'                => $client->full_name,
                    'patient_name'               => $client->full_name,
                    'client_username'            => $client->username,
                    'client_phone'               => $client->phone,
                    'client_email'               => $client->email,
                    'client_national_code'       => $client->national_code,
                    'client_case_number'         => $client->case_number,
                    'client_notes'               => $client->notes,
                    'client_status'              => $client->status?->label ?? $client->status?->key,
                    'client_created_at_jalali'   => $client->created_at ? \Morilog\Jalali\Jalalian::fromCarbon($client->created_at)->format('Y/m/d H:i') : null,
                    'client_creator_name'        => $client->creator?->name,
                ];

                // Expose custom fields from Form Builder schema
                if (class_exists('Modules\\Clients\\Entities\\ClientForm')) {
                    $form = \Modules\Clients\Entities\ClientForm::default();
                    if ($form) {
                        $fields = $form->schema['fields'] ?? [];
                        foreach ($fields as $field) {
                            $fieldId = $field['id'] ?? null;
                            if ($fieldId && !\Modules\Clients\Entities\ClientForm::isSystemFieldId($fieldId)) {
                                $metaVal = $client->meta[$fieldId] ?? null;
                                if (is_array($metaVal)) {
                                    $metaVal = implode('، ', $metaVal);
                                }
                                $clientTokens["client_custom_{$fieldId}"] = $metaVal;
                            }
                        }
                    }
                }

                $data['tokens'] = array_merge($clientTokens, $data['tokens']);
            }
        }

        // Handle INVOICE context
        if ($instance->related_type === 'INVOICE' && class_exists('Modules\\Services\\App\\Http\\Models\\Invoice')) {
            $invoice = \Modules\Services\App\Http\Models\Invoice::with(['customer', 'status', 'items.service', 'payments'])->find($instance->related_id);
            if ($invoice) {
                $data['invoice'] = $invoice;
                if ($invoice->customer) {
                    $data['client'] = $invoice->customer;
                }

                $currencyLabel = $invoice->currency_label ?? 'تومان';

                $invoiceTokens = [
                    'invoice_id'              => $invoice->id,
                    'invoice_number'          => $invoice->invoice_number ?? $invoice->proforma_invoice_number,
                    'invoice_total'           => self::formatCurrencyValue($invoice->total, $currencyLabel),
                    'invoice_total_raw'       => $invoice->total,
                    'invoice_paid_amount'     => self::formatCurrencyValue($invoice->paid_amount, $currencyLabel),
                    'invoice_paid_amount_raw' => $invoice->paid_amount,
                    'invoice_remaining'       => self::formatCurrencyValue($invoice->remainingAmount(), $currencyLabel),
                    'invoice_remaining_raw'   => $invoice->remainingAmount(),
                    'invoice_currency'        => $currencyLabel,
                    'currency'                => $currencyLabel,
                    'invoice_status'          => $invoice->status?->name,
                    'invoice_due_date'        => $invoice->due_date ? \Morilog\Jalali\Jalalian::fromCarbon($invoice->due_date)->format('Y/m/d') : null,
                    'invoice_issue_date'      => $invoice->issue_date ? \Morilog\Jalali\Jalalian::fromCarbon($invoice->issue_date)->format('Y/m/d') : null,
                    'client_name'             => $invoice->client_name,
                    'client_phone'            => $invoice->client_phone,
                    'client_email'            => $invoice->client_email,
                    'invoice_client_name'     => $invoice->client_name,
                    'invoice_client_phone'    => $invoice->client_phone,
                    'invoice_client_email'    => $invoice->client_email,
                    'invoice_is_paid'         => $invoice->isPaid() ? 'بله' : 'خیر',
                    'invoice_is_overdue'      => $invoice->isOverdue() ? 'بله' : 'خیر',
                    'invoice_has_payment'     => $invoice->paid_amount > 0 ? 'بله' : 'خیر',
                ];

                // Add invoice creator info
                if ($invoice->created_by) {
                    $creator = \App\Models\User::find($invoice->created_by);
                    if ($creator) {
                        $invoiceTokens['invoice_creator_name'] = $creator->name;
                        $invoiceTokens['invoice_creator_phone'] = $creator->phone ?? $creator->mobile ?? null;
                    }
                    $data['invoice_creator'] = $creator ?? null;
                }

                $data['tokens'] = array_merge($data['tokens'], $invoiceTokens);
            }
        }

        // Handle PAYMENT context
        if ($instance->related_type === 'PAYMENT' && class_exists('Modules\\Services\\App\\Http\\Models\\Payment')) {
            $payment = \Modules\Services\App\Http\Models\Payment::with(['invoice.customer', 'invoice.status', 'invoice.payments'])->find($instance->related_id);
            if ($payment) {
                $data['payment'] = $payment;
                $invoice = $payment->invoice;
                if ($invoice) {
                    $data['invoice'] = $invoice;
                    if ($invoice->customer) {
                        $data['client'] = $invoice->customer;
                    }
                }

                $currencyLabel = $invoice?->currency_label;
                if (empty($currencyLabel) && class_exists(\Modules\Settings\Entities\Setting::class)) {
                    $currSetting = strtolower(\Modules\Settings\Entities\Setting::where('key', 'currency')->value('value')
                        ?? \Modules\Settings\Entities\Setting::where('key', 'payment_currency')->value('value')
                        ?? 'rial');
                    $currencyLabel = in_array($currSetting, ['rial', 'irr', 'ریال']) ? 'ریال' : 'تومان';
                }
                $currencyLabel = $currencyLabel ?: 'تومان';

                $paymentStatusPersian = self::translatePaymentStatus($payment->status);
                $formattedPaymentAmount = self::formatCurrencyValue($payment->amount, $currencyLabel);
                $methodLabel = $payment->method_label ?? $payment->method;

                $paidAtFormatted = $payment->paid_at
                    ? \Morilog\Jalali\Jalalian::fromCarbon($payment->paid_at)->format('Y/m/d H:i')
                    : ($payment->created_at ? \Morilog\Jalali\Jalalian::fromCarbon($payment->created_at)->format('Y/m/d H:i') : null);

                $formattedInvoiceTotal = ($invoice && is_numeric($invoice->total))
                    ? self::formatCurrencyValue($invoice->total, $currencyLabel)
                    : $invoice?->total;

                $formattedInvoiceRemaining = ($invoice && is_numeric($invoice->remainingAmount()))
                    ? self::formatCurrencyValue($invoice->remainingAmount(), $currencyLabel)
                    : $invoice?->remainingAmount();

                $formattedInvoicePaid = ($invoice && is_numeric($invoice->paid_amount))
                    ? self::formatCurrencyValue($invoice->paid_amount, $currencyLabel)
                    : $invoice?->paid_amount;

                $paymentTokens = [
                    'payment_id'                => $payment->id,
                    'payment_amount'            => $formattedPaymentAmount,
                    'payment_amount_raw'        => $payment->amount,
                    'amount'                    => $formattedPaymentAmount,
                    'amount_raw'                => $payment->amount,
                    'payment_currency'          => $currencyLabel,
                    'currency'                  => $currencyLabel,
                    'payment_method'            => $methodLabel,
                    'payment_method_raw'        => $payment->method,
                    'payment_status'            => $paymentStatusPersian,
                    'payment_status_raw'        => $payment->status,
                    'status'                    => $paymentStatusPersian,
                    'status_raw'                => $payment->status,
                    'payment_paid_at'           => $paidAtFormatted,
                    'payment_date'              => $paidAtFormatted,
                    'payment_gateway'           => $payment->gateway,
                    'payment_ref_id'            => $payment->transaction_id,
                    'payment_transaction_id'   => $payment->transaction_id,
                    'payment_is_late'           => ($invoice && $invoice->due_date && $payment->paid_at && $payment->paid_at->isAfter($invoice->due_date->endOfDay())) ? 'بله' : 'خیر',
                    'invoice_number'            => $invoice?->invoice_number ?? $invoice?->proforma_invoice_number,
                    'payment_invoice_number'   => $invoice?->invoice_number ?? $invoice?->proforma_invoice_number,
                    'invoice_total'             => $formattedInvoiceTotal,
                    'payment_invoice_total'     => $formattedInvoiceTotal,
                    'invoice_total_raw'         => $invoice?->total,
                    'payment_invoice_total_raw' => $invoice?->total,
                    'invoice_remaining'         => $formattedInvoiceRemaining,
                    'payment_invoice_remaining' => $formattedInvoiceRemaining,
                    'invoice_remaining_raw'     => $invoice?->remainingAmount(),
                    'invoice_paid_amount'       => $formattedInvoicePaid,
                    'payment_invoice_paid'      => $formattedInvoicePaid,
                    'invoice_is_paid'           => $invoice?->isPaid() ? 'بله' : 'خیر',
                    'payment_invoice_is_paid'   => $invoice?->isPaid() ? 'بله' : 'خیر',
                    'client_name'               => $invoice?->client_name ?? $payment->invoice?->client_name,
                    'payment_client_name'       => $invoice?->client_name ?? $payment->invoice?->client_name,
                    'client_phone'              => $invoice?->client_phone ?? $payment->invoice?->client_phone,
                    'payment_client_phone'      => $invoice?->client_phone ?? $payment->invoice?->client_phone,
                ];

                $data['tokens'] = array_merge($data['tokens'], $paymentTokens);
            }
        }

        // Handle ORDER context
        if ($instance->related_type === 'ORDER' && class_exists('Modules\\Services\\App\\Http\\Models\\Order')) {
            $order = \Modules\Services\App\Http\Models\Order::with(['customer', 'status', 'service', 'invoice'])->find($instance->related_id);
            if ($order) {
                $data['order'] = $order;
                if ($order->invoice) {
                    $data['invoice'] = $order->invoice;
                }

                $currencyLabel = $order->currency_label ?? 'تومان';

                $orderTokens = [
                    'order_id'           => $order->id,
                    'order_number'       => $order->order_number,
                    'order_status'       => $order->status?->name,
                    'order_total'        => self::formatCurrencyValue($order->total_amount, $currencyLabel),
                    'order_total_raw'    => $order->total_amount,
                    'order_currency'     => $currencyLabel,
                    'currency'           => $currencyLabel,
                    'order_service_name' => $order->service?->name ?? $order->notes,
                    'order_issue_date'   => $order->issue_date ? \Morilog\Jalali\Jalalian::fromCarbon($order->issue_date)->format('Y/m/d') : null,
                    'order_renewal_date' => $order->renewal_date ? \Morilog\Jalali\Jalalian::fromCarbon($order->renewal_date)->format('Y/m/d') : null,
                    'client_name'        => $order->client_name,
                    'client_phone'       => $order->client_phone,
                    'order_client_name'  => $order->client_name,
                    'order_client_phone' => $order->client_phone,
                    'order_client_email' => $order->client_email,
                ];

                if ($order->created_by) {
                    $creator = \App\Models\User::find($order->created_by);
                    if ($creator) {
                        $orderTokens['order_creator_name'] = $creator->name;
                        $orderTokens['order_creator_phone'] = $creator->phone ?? $creator->mobile ?? null;
                    }
                    $data['order_creator'] = $creator ?? null;
                }

                $data['tokens'] = array_merge($data['tokens'], $orderTokens);
            }
        }

        // Handle SERVICE context
        if ($instance->related_type === 'SERVICE' && class_exists('Modules\\Services\\App\\Http\\Models\\Service')) {
            $service = \Modules\Services\App\Http\Models\Service::with(['status'])->find($instance->related_id);
            if ($service) {
                $data['service'] = $service;

                $currencyLabel = 'تومان';
                if (class_exists(\Modules\Settings\Entities\Setting::class)) {
                    $currSetting = strtolower(\Modules\Settings\Entities\Setting::where('key', 'currency')->value('value')
                        ?? \Modules\Settings\Entities\Setting::where('key', 'payment_currency')->value('value')
                        ?? 'rial');
                    $currencyLabel = in_array($currSetting, ['rial', 'irr', 'ریال']) ? 'ریال' : 'تومان';
                }

                $serviceTokens = [
                    'service_id'           => $service->id,
                    'service_name'         => $service->name,
                    'service_status'       => $service->status?->name,
                    'service_price'        => self::formatCurrencyValue($service->base_price, $currencyLabel),
                    'service_price_raw'    => $service->base_price,
                    'service_currency'     => $currencyLabel,
                    'currency'             => $currencyLabel,
                    'service_type'         => $service->billing_type,
                ];

                $data['tokens'] = array_merge($data['tokens'], $serviceTokens);
            }
        }

        return $data;
    }

    protected function buildRoleTokens(array $assignedByRole, array $cureAssignableRoles): array
    {
        $tokens = [];
        $roles = \Spatie\Permission\Models\Role::whereIn('id', $cureAssignableRoles)->get();
        
        foreach ($roles as $role) {
            $users = $assignedByRole[$role->id] ?? [];
            $first = $users[0] ?? null;
            
            $roleSlug = preg_replace('/[^a-zA-Z0-9_\x7f-\xff]/u', '_', $role->name);
            $roleSlug = trim(preg_replace('/_+/', '_', $roleSlug), '_');
            if (empty($roleSlug)) {
                $roleSlug = 'role_' . $role->id;
            }
            
            $tokens["plan_role_{$roleSlug}_name"] = $first['name'] ?? '';
            $tokens["plan_role_{$roleSlug}_phone"] = $first['phone'] ?? '';
            $tokens["plan_role_{$roleSlug}_all_names"] = implode('، ', array_column($users, 'name'));
        }
        
        return $tokens;
    }

    protected function resolveClientId(WorkflowInstance $instance): ?int
    {
        if ($instance->related_type === 'TREATMENT_PLAN') {
            if (file_exists(base_path('Modules/Booking/App/Models/TreatmentPlan.php')) && class_exists('Modules\\Booking\\App\\Models\\TreatmentPlan')) {
                $plan = \Modules\Booking\App\Models\TreatmentPlan::find($instance->related_id);
                return $plan?->client_id;
            }
        } elseif ($instance->related_type === 'APPOINTMENT') {
            if (file_exists(base_path('Modules/Booking/Entities/Appointment.php')) && class_exists('Modules\\Booking\\Entities\\Appointment')) {
                $appt = \Modules\Booking\Entities\Appointment::find($instance->related_id);
                return $appt?->client_id;
            }
        } elseif ($instance->related_type === 'CLIENT') {
            return $instance->related_id;
        } elseif ($instance->related_type === 'CLIENT_CALL') {
            if (class_exists(\Modules\ClientCalls\Entities\ClientCall::class)) {
                $call = \Modules\ClientCalls\Entities\ClientCall::find($instance->related_id);
                return $call?->client_id;
            }
        } elseif ($instance->related_type === 'TASK' || $instance->related_type === 'FOLLOW_UP') {
            if (class_exists(\Modules\Tasks\Entities\Task::class)) {
                $task = \Modules\Tasks\Entities\Task::find($instance->related_id);
                if ($task && $task->related_type === 'CLIENT') {
                    return $task->related_id;
                }
            }
        } elseif ($instance->related_type === 'RENTAL_BOOKING') {
            if ($this->isPropertiesActive() && class_exists(\Modules\Properties\Entities\PropertyRentalBooking::class)) {
                $booking = \Modules\Properties\Entities\PropertyRentalBooking::find($instance->related_id);
                return $booking?->client_id;
            }
        }
        return null;
    }

    protected function resolveTargetPhone(array $config, array $context): ?string
    {
        $target = $config['target'] ?? 'APPOINTMENT_CLIENT';

        if ($target === 'APPOINTMENT_CLIENT') {
            return $context['tokens']['client_phone'] ?? null;
        }

        if ($target === 'APPOINTMENT_PROVIDER') {
            // Assuming provider has a phone number in User model or profile
            $provider = $context['appointment']->provider ?? null;
            return $provider?->phone ?? $provider?->mobile ?? null;
        }

        if ($target === 'INVOICE_CLIENT' || $target === 'ORDER_CLIENT' || $target === 'PAYMENT_CLIENT') {
            return $context['tokens']['client_phone'] ?? null;
        }

        if ($target === 'INVOICE_CREATOR') {
            $invoice = $context['invoice'] ?? null;
            if ($invoice && $invoice->created_by) {
                $creator = \App\Models\User::find($invoice->created_by);
                return $creator?->phone ?? $creator?->mobile ?? null;
            }
            return null;
        }

        if ($target === 'ORDER_CREATOR') {
            $order = $context['order'] ?? null;
            if ($order && $order->created_by) {
                $creator = \App\Models\User::find($order->created_by);
                return $creator?->phone ?? $creator?->mobile ?? null;
            }
            return null;
        }

        // New target for Statement Provider
        if ($target === 'STATEMENT_PROVIDER') {
            return $context['tokens']['provider_phone'] ?? null;
        }

        if ($target === 'SPECIFIC_USER') {
            $userId = $config['target_user_id'] ?? null;
            if ($userId) {
                $user = User::find($userId);
                return $user?->phone ?? $user?->mobile ?? null;
            }
        }

        if ($target === 'CUSTOM_PHONE') {
            return $config['phone'] ?? null;
        }

        if ($target === 'TREATMENT_PLAN_CLIENT') {
            return $context['tokens']['client_phone'] ?? null;
        }

        if ($target === 'TREATMENT_PLAN_CREATOR') {
            return $context['tokens']['creator_phone'] ?? null;
        }

        if (str_starts_with($target, 'TREATMENT_PLAN_ROLE_')) {
            $roleId = (int) str_replace('TREATMENT_PLAN_ROLE_', '', $target);
            $assignedUsers = $context['assigned_users_by_role'][$roleId] ?? [];
            return $assignedUsers[0]['phone'] ?? null;
        }

        if ($target === 'CLIENT') {
            return $context['tokens']['client_phone'] ?? null;
        }

        if ($target === 'CLIENT_CREATOR') {
            $creator = $context['client']->creator ?? null;
            return $creator?->phone ?? $creator?->mobile ?? null;
        }

        if ($target === 'CALL_CREATOR' && isset($context['call'])) {
            $user = $context['call']->user ?? null;
            return $user?->phone ?? $user?->mobile ?? null;
        }

        if (($target === 'TASK_CREATOR' || $target === 'FOLLOWUP_CREATOR') && (isset($context['task']) || isset($context['followup']))) {
            $taskObj = $context['task'] ?? $context['followup'];
            $user = \App\Models\User::find($taskObj->creator_id);
            return $user?->phone ?? $user?->mobile ?? null;
        }

        if (($target === 'TASK_ASSIGNEE' || $target === 'FOLLOWUP_ASSIGNEE') && (isset($context['task']) || isset($context['followup']))) {
            $taskObj = $context['task'] ?? $context['followup'];
            $user = \App\Models\User::find($taskObj->assignee_id);
            return $user?->phone ?? $user?->mobile ?? null;
        }

        if ($target === 'RENTAL_GUEST') {
            return $context['tokens']['guest_phone'] ?? $context['tokens']['client_phone'] ?? null;
        }

        if (in_array($target, ['RENTAL_HOST', 'PROPERTY_HOST', 'HOST_USER'], true)) {
            return $context['tokens']['host_phone'] ?? null;
        }

        if ($target === 'PROPERTY_OWNER') {
            return $context['tokens']['owner_phone'] ?? null;
        }

        if ($target === 'PROPERTY_AGENT') {
            return $context['tokens']['agent_phone'] ?? null;
        }

        return null;
    }

    protected function resolveSmsParams(array $paramKeys, array $context): array
    {
        $tokens = $context['tokens'] ?? [];
        $params = [];
        foreach ($paramKeys as $key) {
            // If key is a token name, use its value. If it's a raw string (not in tokens), use it as is?
            // For now, we assume keys are token names from the dropdown.
            $params[] = $tokens[$key] ?? $key;
        }
        return $params;
    }

    protected function renderTemplate(string $template, array $context, array $indexedParams = []): string
    {
        $tokens = $context['tokens'] ?? [];

        // Replace indexed placeholders {0}, {1}, ...
        if (!empty($indexedParams)) {
            foreach ($indexedParams as $idx => $value) {
                $template = str_replace('{' . $idx . '}', (string) $value, $template);
            }
        }

        // Replace named placeholders like {client_name}
        foreach ($tokens as $key => $value) {
            $template = str_replace('{' . $key . '}', (string) $value, $template);
        }

        return $template;
    }

    public function calcTaskDueAt(?int $assigneeId, int $offsetDays, $baseDate): \Illuminate\Support\Carbon
    {
        $base = $baseDate ? \Illuminate\Support\Carbon::parse($baseDate) : now();

        $bookingEnabled = $this->isModuleEnabled('Booking')
            && class_exists('\Modules\Booking\Entities\BookingAvailabilityRule')
            && class_exists('\Modules\Booking\Entities\BookingAvailabilityException');

        if ($bookingEnabled && $assigneeId) {
            // Check if provider has schedule rules
            $hasSchedule = \Modules\Booking\Entities\BookingAvailabilityRule::query()
                ->where('scope_type', \Modules\Booking\Entities\BookingAvailabilityRule::SCOPE_SERVICE_PROVIDER)
                ->where('scope_id', $assigneeId)
                ->exists();

            if ($hasSchedule) {
                $current = $base->copy();

                if ($offsetDays <= 0) {
                    // Check if open on base date
                    if ($this->isProviderOpenOnDate($assigneeId, $current)) {
                        return $current;
                    }
                    // Otherwise search for the first open day
                    $safetyCounter = 0;
                    while ($safetyCounter < 365) {
                        $current->addDay();
                        $safetyCounter++;
                        if ($this->isProviderOpenOnDate($assigneeId, $current)) {
                            return $current;
                        }
                    }
                    return $base->copy();
                }

                $workDaysRemaining = $offsetDays;
                $safetyCounter = 0;

                while ($workDaysRemaining > 0 && $safetyCounter < 365) {
                    $current->addDay();
                    $safetyCounter++;

                    // Check if open on this day
                    $isOpen = $this->isProviderOpenOnDate($assigneeId, $current);
                    if ($isOpen) {
                        $workDaysRemaining--;
                    }
                }

                return $current;
            }
        }

        return $offsetDays <= 0 ? $base : $base->copy()->addDays($offsetDays);
    }

    /**
     * Check if a provider is open on a specific date based on rules and exceptions.
     */
    protected function isProviderOpenOnDate(int $providerUserId, \Illuminate\Support\Carbon $date): bool
    {
        $localDateStr = $date->toDateString();

        // 1. Check Exception
        $exception = \Modules\Booking\Entities\BookingAvailabilityException::query()
            ->where('scope_type', \Modules\Booking\Entities\BookingAvailabilityException::SCOPE_SERVICE_PROVIDER)
            ->where('scope_id', $providerUserId)
            ->whereDate('local_date', $localDateStr)
            ->first();

        if ($exception) {
            return !$exception->is_closed;
        }

        // 2. Check Rule
        $weekday = ((int)$date->dayOfWeek + 1) % 7; // 0=Sat .. 6=Fri
        $rule = \Modules\Booking\Entities\BookingAvailabilityRule::query()
            ->where('scope_type', \Modules\Booking\Entities\BookingAvailabilityRule::SCOPE_SERVICE_PROVIDER)
            ->where('scope_id', $providerUserId)
            ->where('weekday', $weekday)
            ->first();

        if ($rule) {
            return !$rule->is_closed;
        }

        return false;
    }
}
