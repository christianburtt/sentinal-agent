<?php

namespace App\Ai\Tools;

use App\Models\Customer;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class IssueRefundTool implements Tool
{
    public function description(): Stringable|string
    {
        return 'Issue a monetary refund to a customer. Subject to company refund policy limits.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'customer_id' => $schema->integer()
                ->description('The numeric ID of the customer.')
                ->required(),
            'amount' => $schema->number()
                ->description('The dollar amount to refund (e.g. 25.00).')
                ->required(),
            'reason' => $schema->string()
                ->enum(['billing_error', 'service_outage', 'goodwill'])
                ->description('The categorized reason for the refund.')
                ->required(),
        ];
    }

    public function handle(Request $request): Stringable|string
    {
        $customer = Customer::with('subscription')->find($request['customer_id']);

        if (! $customer || ! $customer->subscription) {
            return json_encode(['status' => 'rejected', 'reason' => 'Customer or subscription not found.']);
        }

        $amount = (float) $request['amount'];
        $maxAllowed = min(100.00, (float) $customer->subscription->monthly_amount);

        // DETERMINISTIC GUARDRAIL: Hard cap enforced in code, never trusted to the prompt
        if ($amount <= 0 || $amount > $maxAllowed) {
            return json_encode([
                'status' => 'rejected',
                'reason' => "Policy violation: Refund of \${$amount} exceeds maximum allowed refund of \${$maxAllowed} for this customer.",
            ]);
        }

        // In production, call Stripe here and log an audit record
        return json_encode([
            'status' => 'approved',
            'refunded_amount' => $amount,
            'customer_email' => $customer->email,
            'reason' => $request['reason'],
        ]);
    }
}
