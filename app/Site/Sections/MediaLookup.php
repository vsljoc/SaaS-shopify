<?php

declare(strict_types=1);

namespace App\Site\Sections;

/**
 * Resolves stored media ids to image data for rendering, in one query per page. Implemented by
 * the site media repository; runs inside the tenant context.
 */
interface MediaLookup
{
    /**
     * @param  list<int>  $ids
     * @return array<int, array{url: string, srcset: string, alt: string, width: ?int, height: ?int}>
     */
    public function resolve(array $ids): array;
}
