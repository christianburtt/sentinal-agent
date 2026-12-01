<?php

namespace App\Ai\Rag;

use App\Models\DocumentChunk;
use Laravel\Ai\Embeddings;

class DocumentIngestor
{
    public function __construct(
        protected MarkdownChunker $chunker = new MarkdownChunker,
    ) {}

    public function ingest(string $sourceTitle, string $markdown): int
    {
        $chunks = $this->chunker->chunk($markdown);

        if (empty($chunks)) {
            return 0;
        }

        // Prepend heading to text before embedding so semantic context includes the section title
        $textsToEmbed = array_map(
            fn (array $chunk) => ($chunk['section_heading'] ? "{$chunk['section_heading']}: " : '').$chunk['content'],
            $chunks
        );

        $response = Embeddings::for($textsToEmbed)->generate();

        foreach ($chunks as $index => $chunk) {
            DocumentChunk::create([
                'source_title' => $sourceTitle,
                'section_heading' => $chunk['section_heading'],
                'content' => $chunk['content'],
                'embedding' => $response->embeddings[$index],
            ]);
        }

        return count($chunks);
    }
}
