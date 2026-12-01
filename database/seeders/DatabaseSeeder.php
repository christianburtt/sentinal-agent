<?php

namespace Database\Seeders;

use App\Ai\Rag\DocumentIngestor;
use App\Models\Customer;
use App\Models\DocumentChunk;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(DocumentIngestor $ingestor): void
    {
        // 1. Seed sample customer + active Pro subscription ($49/mo)
        $customer = Customer::updateOrCreate(
            ['email' => 'jane@example.com'],
            [
                'name' => 'Jane Doe',
                'lifetime_value' => 450.00,
            ]
        );

        $customer->subscription()->updateOrCreate(
            ['customer_id' => $customer->id],
            [
                'plan' => 'pro',
                'status' => 'active',
                'monthly_amount' => 49.00,
            ]
        );

        // 2. Seed Engineering Runbook into Hybrid RAG store (pgvector + tsvector)
        $sourceTitle = 'Sentinel Engineering Runbook';
        DocumentChunk::where('source_title', $sourceTitle)->delete();

        $runbook = <<<'MD'
        ## Webhook Signature Verification
        All incoming webhooks include an `X-Sentinel-Signature` header signed with HMAC-SHA256 using your workspace secret. If verification fails, ensure your server reads the raw request body before JSON parsing, as whitespace normalization alters the digest.

        ## Authentication & API Error Codes
        | Error Code | HTTP Status | Root Cause | Resolution |
        | :--- | :--- | :--- | :--- |
        | `ERR_9042_AUTH` | 401 | Expired short-lived JWT scoped to legacy v1 gateway | Rotate client credentials via `/v2/oauth/token` and enforce clock skew < 30s |
        | `ERR_9108_RATE` | 429 | Burst limit exceeded (120 req/min on Starter plan) | Implement exponential backoff with jitter or upgrade to Pro tier |
        | `ERR_9501_SYNC` | 503 | Downstream ledger lock timeout during batch settlement | Safe to retry idempotently after 5 seconds using the same `Idempotency-Key` |

        ## Refund Eligibility Policy
        Customers on active Pro or Enterprise plans are eligible for instant automated refunds up to $100 or one month of subscription fees, whichever is lower, for verified service outages, duplicate billing errors, or approved goodwill adjustments.
        MD;

        $chunksCount = $ingestor->ingest($sourceTitle, $runbook);

        $this->command?->info("Seeded Jane Doe and {$chunksCount} runbook chunks into pgvector.");
    }
}
