<?php

namespace App\Ai\Tools;

use App\Ai\Rag\ChunkReranker;
use App\Ai\Rag\HybridRetriever;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class SearchRunbookTool implements Tool
{
    public function __construct(
        protected HybridRetriever $retriever = new HybridRetriever,
        protected ChunkReranker $reranker = new ChunkReranker,
    ) {}

    public function description(): Stringable|string
    {
        return 'Search the internal engineering runbook and company policies for error codes, troubleshooting steps, webhook setup, or refund rules.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'query' => $schema->string()
                ->description('The specific technical question, error code (e.g. ERR_9042_AUTH), or policy topic to search for.')
                ->required(),
        ];
    }

    public function handle(Request $request): Stringable|string
    {
        $candidates = $this->retriever->search($request['query'], limit: 6);
        $verified = $this->reranker->rerank($request['query'], $candidates, minProbability: 0.70, topN: 3);

        if ($verified->isEmpty()) {
            return json_encode([
                'found' => false,
                'message' => 'No relevant documentation found in the runbook. Do not guess or invent technical steps.',
            ]);
        }

        return json_encode([
            'found' => true,
            'sources' => $verified->map(fn ($chunk) => [
                'source' => $chunk->source_title,
                'section' => $chunk->section_heading,
                'content' => $chunk->content,
                'confidence_probability' => round($chunk->rerank_probability, 4),
            ])->all(),
        ]);
    }
}
