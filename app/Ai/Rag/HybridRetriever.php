<?php

namespace App\Ai\Rag;

use App\Models\DocumentChunk;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Laravel\Ai\Embeddings;

class HybridRetriever
{
    /**
     * Retrieve top candidate chunks using Vector + Keyword search fused via Reciprocal Rank Fusion (RRF).
     *
     * @return Collection<int, DocumentChunk>
     */
    public function search(string $query, int $limit = 8, int $rrfK = 60): Collection
    {
        // 1. Generate query embedding for dense semantic search
        $queryVector = Embeddings::for([$query])->generate()->embeddings[0];
        $vectorLiteral = '['.implode(',', $queryVector).']';

        // 2. Dense Vector Top-K (cosine distance <=>)
        $vectorResults = DB::table('document_chunks')
            ->select('id', DB::raw("embedding <=> '{$vectorLiteral}'::vector AS distance"))
            ->orderByRaw("embedding <=> '{$vectorLiteral}'::vector")
            ->limit(20)
            ->get();

        // Convert "What does error code ERR_9042_AUTH mean?" -> "What | does | error | code | ERR_9042_AUTH | mean"
        $terms = preg_split('/[^a-zA-Z0-9_]+/', $query, -1, PREG_SPLIT_NO_EMPTY);
        $orQuery = implode(' | ', $terms);

        $keywordResults = collect();
        if ($orQuery !== '') {
            $keywordResults = DB::table('document_chunks')
                ->select('id', DB::raw("ts_rank_cd(search_vector, to_tsquery('english', ?)) AS rank"))
                ->whereRaw("search_vector @@ to_tsquery('english', ?)", [$orQuery, $orQuery])
                ->orderByDesc('rank')
                ->limit(20)
                ->get();
        }

        // 4. Reciprocal Rank Fusion (RRF): score = 1/(k + rank_vector) + 1/(k + rank_keyword)
        $scores = [];

        foreach ($vectorResults as $rank => $row) {
            $scores[$row->id] = ($scores[$row->id] ?? 0.0) + (1.0 / ($rrfK + $rank + 1));
        }

        foreach ($keywordResults as $rank => $row) {
            $scores[$row->id] = ($scores[$row->id] ?? 0.0) + (1.0 / ($rrfK + $rank + 1));
        }

        if (empty($scores)) {
            return collect();
        }

        arsort($scores);
        $topIds = array_slice(array_keys($scores), 0, $limit);

        $chunks = DocumentChunk::whereIn('id', $topIds)->get()->keyBy('id');

        return collect($topIds)
            ->map(function (int $id) use ($chunks, $scores) {
                $chunk = $chunks->get($id);
                if ($chunk) {
                    $chunk->rrf_score = round($scores[$id], 5);
                }

                return $chunk;
            })
            ->filter()
            ->values();
    }
}
