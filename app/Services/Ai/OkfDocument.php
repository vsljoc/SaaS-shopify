<?php

declare(strict_types=1);

namespace App\Services\Ai;

use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Yaml\Yaml;

class OkfDocument
{
    public const MAX_BODY = 250000;

    public function extract(string $text): array
    {
        $text = preg_replace('/^\xEF\xBB\xBF/', '', $text);
        if (! mb_check_encoding($text, 'UTF-8') || preg_match('/[\x00-\x08\x0B\x0E-\x1F]/', $text)) {
            throw ValidationException::withMessages(['file' => 'Upload UTF-8 text without binary control characters.']);
        }
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $metadata = [];
        if (str_starts_with($text, "---\n")) {
            $end = strpos($text, "\n---\n", 4);
            if ($end === false || $end > 16384) {
                throw ValidationException::withMessages(['file' => 'The YAML frontmatter is incomplete or exceeds 16 KB.']);
            }
            $frontmatter = substr($text, 4, $end - 4);
            // Uploaded frontmatter uses a bounded subset; aliases/anchors are unnecessary for source documents.
            if (preg_match('/(?:^|[\s\[\]{},:])[&*][a-zA-Z0-9_-]+/m', $frontmatter)) {
                throw ValidationException::withMessages(['file' => 'Expand YAML anchors and aliases before uploading.']);
            }
            try {
                $parsed = Yaml::parse($frontmatter, Yaml::PARSE_EXCEPTION_ON_INVALID_TYPE);
                if (! is_array($parsed) || array_is_list($parsed)) {
                    throw new \RuntimeException;
                }
                // Bound depth/serialization and preserve unknown metadata as data only.
                $metadata = json_decode(json_encode($parsed, JSON_THROW_ON_ERROR, 24), true, 24, JSON_THROW_ON_ERROR);
            } catch (\Throwable) {
                throw ValidationException::withMessages(['file' => 'The frontmatter must be a small YAML mapping without object tags or duplicate keys.']);
            }
            $text = substr($text, $end + 5);
        }
        $text = trim($text);
        if ($text === '' || strlen($text) > self::MAX_BODY) {
            throw ValidationException::withMessages(['content' => 'Provide between 1 and 250,000 bytes of extracted text. Split larger documents into smaller sources.']);
        }

        return ['body' => $text, 'metadata' => $metadata];
    }

    public function document(object $version, string $sourceId): string
    {
        $meta = json_decode($version->metadata ?? '{}', true) ?: [];
        $meta['type'] = is_string($meta['type'] ?? null) && trim($meta['type']) !== '' ? $meta['type'] : 'Reference';
        $meta['title'] = $version->title;
        $meta['generated'] = ['by' => 'human:'.$version->created_by, 'at' => CarbonImmutable::parse($version->created_at)->utc()->toRfc3339String()];
        // Imported verification is never promoted to a local review.
        unset($meta['verified'], $meta['superseded_by']);
        $meta['status'] = $version->status === 'approved' ? 'stable' : 'draft';
        if ($version->reviewed_at && $version->reviewed_by) {
            $meta['verified'] = [['by' => 'human:'.$version->reviewed_by, 'at' => CarbonImmutable::parse($version->reviewed_at)->utc()->toRfc3339String()]];
        }
        $meta['x-studio-source-id'] = $sourceId;
        $meta['x-studio-version'] = (int) $version->number;
        $meta['x-studio-audience'] = $version->audience;

        return "---\n".Yaml::dump($meta, 24, 2, Yaml::DUMP_MULTI_LINE_LITERAL_BLOCK)."---\n\n".$version->body."\n";
    }
}
