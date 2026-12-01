<?php

namespace App\Ai\Rag;

class MarkdownChunker
{
    /**
     * Split Markdown into structure-aware chunks that preserve headings, tables, and code blocks.
     *
     * @return array<int, array{section_heading: string|null, content: string}>
     */
    public function chunk(string $markdown, int $maxChars = 1200): array
    {
        // Split by level 2 or 3 headings while keeping the heading attached to its section
        $sections = preg_split('/(?=^#{2,3}\s+)/m', trim($markdown), -1, PREG_SPLIT_NO_EMPTY);
        $chunks = [];

        foreach ($sections as $section) {
            $lines = explode("\n", trim($section));
            $heading = null;

            if (preg_match('/^#{2,3}\s+(.+)$/', $lines[0], $matches)) {
                $heading = trim($matches[1]);
                array_shift($lines);
            }

            $body = trim(implode("\n", $lines));
            if ($body === '') {
                continue;
            }

            // If the section fits cleanly, keep it whole (preserves tables & code blocks!)
            if (mb_strlen($body) <= $maxChars) {
                $chunks[] = [
                    'section_heading' => $heading,
                    'content' => $body,
                ];

                continue;
            }

            // Otherwise split by blank-line blocks (paragraphs/tables/code fences) rather than raw chars
            $blocks = preg_split('/\n{2,}/', $body);
            $buffer = '';

            foreach ($blocks as $block) {
                if ($buffer !== '' && (mb_strlen($buffer) + mb_strlen($block) + 2) > $maxChars) {
                    $chunks[] = [
                        'section_heading' => $heading,
                        'content' => trim($buffer),
                    ];
                    $buffer = $block;
                } else {
                    $buffer = $buffer === '' ? $block : $buffer."\n\n".$block;
                }
            }

            if (trim($buffer) !== '') {
                $chunks[] = [
                    'section_heading' => $heading,
                    'content' => trim($buffer),
                ];
            }
        }

        return $chunks;
    }
}
