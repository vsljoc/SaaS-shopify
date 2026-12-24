<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Tenant;
use App\Models\User;
use App\Repositories\SitePageRepository;
use App\Services\Ai\AiGateway;
use App\Support\SiteAccess;

final class EditorAiPlanner
{
    public function __construct(private readonly AiGateway $gateway, private readonly SitePageRepository $pages) {}

    public function plan(User $actor, Tenant $site, string $request, string $idempotencyKey): array
    {
        SiteAccess::authorizeManage($actor, $site);
        $plan = $this->gateway->plan($actor, $site, $request, $idempotencyKey);
        $reply = is_string($plan['reply'] ?? null) ? mb_substr(trim($plan['reply']), 0, 500) : '';
        if ($plan['action'] === 'answer') {
            return ['action' => 'answer', 'label' => null, 'page_id' => null, 'reply' => $reply ?: 'Please describe your request.'];
        }
        $label = is_string($plan['label'] ?? null) ? trim($plan['label']) : '';
        if ($label === '' || mb_strlen($label) > 40 || preg_match('/[\x00-\x1f\x7f]/u', $label)) {
            return ['action' => 'answer', 'label' => null, 'page_id' => null, 'reply' => 'What should the new header link say?'];
        }
        $target = is_string($plan['target_page'] ?? null) ? mb_strtolower(trim($plan['target_page'])) : '';
        $pages = $this->pages->snapshot($site)['pages'];
        $page = collect($pages)->first(static fn ($page) => $target !== '' &&
            (mb_strtolower((string) $page->title) === $target || mb_strtolower((string) ($page->slug ?? '')) === trim($target, '/')));

        return ['action' => 'add_header_link', 'label' => $label, 'page_id' => $page ? (int) $page->id : null,
            'reply' => $reply ?: 'Choose the page this link should open, then review the change.'];
    }
}
