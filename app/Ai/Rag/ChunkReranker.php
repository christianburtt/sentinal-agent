<?php

namespace App\Ai\Rag;

use App\Models\DocumentChunk;
use Illuminate\Support\Collection;
use Laravel\Ai\Classification;
use Laravel\Ai\Classification\Boolean;

class ChunkReranker
{
    /**
     * Rerank hybrid retrieval candidates in parallel using TypeSafe Jev via Laravel AI SDK.
     *
     * @param  Collection<int, DocumentChunk>  $candidates
     * @return Collection<int, DocumentChunk>
     */
    public function rerank(
        string $query,
        Collection $candidates,
        float $minProbability = 0.70,
        int $topN = 3,
    ): Collection {
        if ($candidates->isEmpty()) {
            return collect();
        }

        // 1. Build structured state containing the query and all candidate chunks
        $chunksState = [];

        foreach ($candidates as $chunk) {
            $chunksState["chunk_{$chunk->id}"] = [
                'section' => $chunk->section_heading,
                'content' => $chunk->content,
            ];
        }

        $classification = Classification::of([
            'user_query' => $query,
            'candidates' => $chunksState,
        ]);

        // 2. Register one parallel Boolean (Jev Noul) question per candidate chunk
        foreach ($candidates as $chunk) {
            $key = "chunk_{$chunk->id}";

            $classification->question($key, new Boolean(
                instructions: "Does candidate `{$key}` contain specific facts, error codes, or instructions that directly help answer `user_query`?",
                criteria: [
                    'true' => 'The chunk directly answers the question or provides essential technical/policy facts needed to resolve it.',
                    'false' => 'The chunk is about a different topic, or only shares generic words (like "error" or "account") without answering the query.',
                ],
            ));
        }

        $result = $classification->classify(provider: 'typesafe');

        // 3. Filter by calibrated probability and sort descending
        return $candidates
            ->map(function (DocumentChunk $chunk) use ($result) {
                $key = "chunk_{$chunk->id}";
                $chunk->rerank_probability = (float) ($result[$key]->probability ?? 0.0);

                return $chunk;
            })
            ->filter(fn (DocumentChunk $chunk) => $chunk->rerank_probability >= $minProbability)
            ->sortByDesc('rerank_probability')
            ->take($topN)
            ->values();
    }
}
