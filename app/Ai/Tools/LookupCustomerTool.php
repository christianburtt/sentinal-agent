<?php

namespace App\Ai\Tools;

use App\Models\Customer;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class LookupCustomerTool implements Tool
{
    public function description(): Stringable|string
    {
        return 'Look up a customer profile and their active subscription details by email address.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'email' => $schema->string()
                ->description('The exact email address of the customer.')
                ->required(),
        ];
    }

    public function handle(Request $request): Stringable|string
    {
        $customer = Customer::with('subscription')
            ->where('email', $request['email'])
            ->first();

        if (! $customer) {
            // Returning a clear message lets the LLM recover gracefully instead of crashing
            return json_encode(['error' => "No customer found with email {$request['email']}."]);
        }

        return json_encode([
            'customer_id' => $customer->id,
            'name' => $customer->name,
            'email' => $customer->email,
            'lifetime_value' => $customer->lifetime_value,
            'subscription' => $customer->subscription ? [
                'plan' => $customer->subscription->plan,
                'status' => $customer->subscription->status,
                'monthly_amount' => $customer->subscription->monthly_amount,
            ] : null,
        ]);
    }
}
