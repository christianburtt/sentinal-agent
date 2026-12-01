<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $isPostgres = DB::getDriverName() === 'pgsql';

        if ($isPostgres) {
            Schema::ensureVectorExtensionExists();
        }

        Schema::create('document_chunks', function (Blueprint $table) use ($isPostgres) {
            $table->id();
            $table->string('source_title');
            $table->string('section_heading')->nullable();
            $table->text('content');
            if ($isPostgres) {
                $table->vector('embedding', dimensions: 1536)->nullable();
            } else {
                $table->json('embedding')->nullable();
            }
            $table->timestamps();
            $table->softDeletes();
        });

        if ($isPostgres) {
            // Add a native PostgreSQL generated tsvector column + GIN index for fast keyword/BM25 search
            DB::statement("ALTER TABLE document_chunks ADD COLUMN search_vector tsvector GENERATED ALWAYS AS (to_tsvector('english', coalesce(section_heading, '') || ' ' || content)) STORED");
            DB::statement('CREATE INDEX document_chunks_search_idx ON document_chunks USING GIN (search_vector)');

            // HNSW index for fast approximate nearest-neighbor vector search
            DB::statement('CREATE INDEX document_chunks_embedding_idx ON document_chunks USING hnsw (embedding vector_cosine_ops)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('document_chunks');
    }
};
