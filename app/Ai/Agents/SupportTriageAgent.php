<?php

namespace App\Ai\Agents;

use App\Ai\Tools\IssueRefundTool;
use App\Ai\Tools\LookupCustomerTool;
use App\Ai\Tools\SearchRunbookTool;
use Closure;
use Laravel\Ai\Attributes\Model;
use Laravel\Ai\Attributes\Provider;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\PendingStep;
use Laravel\Ai\Promptable;
use Laravel\Ai\Providers\Tools\ProviderTool;
use Stringable;

#[Provider('opper')]
#[Model('munito/deepseek-v4.1-flash-1017')]
class SupportTriageAgent implements Agent, Conversational, HasTools
{
    use Promptable;

    public array $calledTools = [];

    /**
     * Get the instructions that the agent should follow.
     */
    public function instructions(): Stringable|string
    {
        return <<<'PROMPT'
        You are a senior customer support triage agent.
        1. Always look up the customer's account using LookupCustomerTool before taking any account or refund action.
        2. Once you have the customer's ID, proceed immediately in the same turn to call IssueRefundTool if the user requested a refund—let IssueRefundTool enforce the exact dollar limits and allowed reasons (billing_error, service_outage, goodwill).
        3. Use SearchRunbookTool for technical error codes, webhook issues, or general policy questions. Never invent technical steps or error codes not returned by the runbook.
        4. If a tool rejects an action due to policy limits, explain the exact limit clearly and politely to the user.
        5. Only state facts returned by your tools—do not invent payout timelines, payment methods, or policies not present in tool responses.
        PROMPT;
    }

    /**
     * Get the list of messages comprising the conversation so far.
     *
     * @return Message[]
     */
    public function messages(): iterable
    {
        return [];
    }

    /**
     * Get the tools available to the agent.
     *
     * @return list<Agent|Tool|ProviderTool>
     */
    public function tools(): iterable
    {
        return [
            new LookupCustomerTool,
            new IssueRefundTool,
            new SearchRunbookTool,
        ];
    }

    public function middleware(): array
    {
        return [
            function (PendingStep $step, Closure $next) {
                $toolCalls = collect($step->tools)->pluck('name')->all();

                logger()->info("Agent step #{$step->number}", [
                    'tool_calls' => $toolCalls,
                ]);

                $this->calledTools = array_merge($this->calledTools, $toolCalls);

                return $next($step);
            },
        ];
    }
}
