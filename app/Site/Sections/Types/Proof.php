<?php

declare(strict_types=1);

namespace App\Site\Sections\Types;

use App\Repositories\SiteProjectRepository;
use App\Site\Sections\Field;
use App\Site\Sections\RenderContext;
use App\Site\Sections\SectionType;
use App\Site\TemplateDemo;

/**
 * Three facts from the site's own records: how many projects are published, the newest one, and
 * an email address. Hidden until a project is published, so it never shows a zero.
 */
final class Proof extends SectionType
{
    public function key(): string { return 'proof'; }

    public function name(): string { return 'At a glance'; }

    public function group(): string { return 'work'; }

    public function description(): string { return 'Three facts in a strip: your project count, the newest project and your email.'; }

    public function kinds(): array
    {
        return [self::KIND_WEBSITE];
    }

    public function fields(): array
    {
        return [
            Field::text('count_note', 'Line under the project count', 80),
            Field::link('count_link', 'Project count links to'),
            Field::text('latest_note', 'Line under the newest project', 80),
            Field::text('email', 'Email (optional)', 254),
            Field::text('email_note', 'Line under the email', 80),
        ];
    }

    public function defaults(): array
    {
        return [
            'count_note' => 'Read each one in full below',
            'count_link' => ['kind' => 'url', 'page' => null, 'url' => '#work'],
            'latest_note' => 'Our latest project',
            'email_note' => 'Write to us directly',
        ];
    }

    public function data(array $settings, array $blocks, RenderContext $context): ?array
    {
        if ($context->demo) {
            $all = collect(TemplateDemo::for((string) ($context->template['key'] ?? ''))['projects']);
            $total = $all->count();
            $latest = $all->first();
        } else {
            $repository = app(SiteProjectRepository::class);
            $latest = $repository->publishedForCurrentTenant(1)->first();
            $total = $latest ? $repository->publishedCountForCurrentTenant() : 0;
        }

        return $total > 0 && $latest ? ['total' => $total, 'latest' => $latest] : null;
    }
}
