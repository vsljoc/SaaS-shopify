<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Models\Calendar\BookingPage;
use App\Models\Calendar\Schedule;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Calendar\OwnAddress;
use App\Services\ToolSwitches;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class WidgetDeployments
{
    use AiDatabase;

    /** Kept as the address of a chatbot that shows only on booking pages. Never a real origin, so no website can use it. */
    public const PAGES_ONLY = 'booking-pages';

    public function __construct(private KnowledgeService $knowledge, private AiPlans $plans, private ToolSwitches $tools) {}

    public function origin(string $value): string
    {
        $parts = parse_url(trim($value));
        $host = strtolower($parts['host'] ?? '');
        $local = in_array($host, ['localhost', '127.0.0.1'], true) && app()->environment('local', 'testing');
        $validHost = $local || (filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) && str_contains($host, '.') && ! filter_var($host, FILTER_VALIDATE_IP));
        if (! $parts || ! $validHost || ! in_array($parts['scheme'] ?? '', $local ? ['http', 'https'] : ['https'], true) || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment']) || ! in_array($parts['path'] ?? '', ['', '/'], true)) {
            throw ValidationException::withMessages(['origin' => 'Use an exact HTTPS website origin, such as https://www.example.com, without a path. HTTP localhost is supported only in local development.']);
        }
        $port = $parts['port'] ?? null;

        return $parts['scheme'].'://'.$host.($port && ! (($parts['scheme'] === 'https' && $port === 443) || ($parts['scheme'] === 'http' && $port === 80)) ? ':'.$port : '');
    }

    public function save(User $user, string $assistant, array $data, ?string $id = null): string
    {
        $a = $this->knowledge->assistant($user, $assistant);

        return $this->db()->transaction(function () use ($user, $a, $data, $id) {
            $this->db()->table('workspaces')->where('id', $a->workspace_id)->lockForUpdate()->firstOrFail();
            $limit = $this->plans->limit($a->workspace_id, 'ai.deployments');
            $old = $id ? $this->db()->table('ai_deployments')->where(['id' => $id, 'assistant_id' => $a->id])->firstOrFail() : null;
            $count = $this->db()->table('ai_deployments')->whereIn('workspace_id', app(\App\Services\Billing\PlanLimits::class)->group($a->workspace_id))->count();
            $this->need(($old && empty($data['enabled'])) || ($limit > 0 && ($old || $count < $limit)), 'name', 'Your plan has no room for another chatbot. Remove one you do not use, or change the plan.');
            $site = $this->site($user, $data, $old);
            $pagesOnly = ! $site && (array_key_exists('site', $data) ? $data['site'] === 'pages' : ($old->origin ?? null) === self::PAGES_ONLY);
            $origin = $site ? self::siteOrigin($site) : ($pagesOnly ? self::PAGES_ONLY : $this->origin((string) ($data['origin'] ?? '')));
            // Moving from an own site to any other address always needs a new proof of ownership.
            $sameOrigin = $old && $old->origin === $origin && ($old->tenant_id ?? null) === ($site ? (string) $site->getKey() : null);
            // An own site or booking page needs no DNS record: managing it is the proof.
            $verified = $sameOrigin ? $old->verified_at : ($site || $pagesOnly ? now() : null);
            $enabled = (bool) ($data['enabled'] ?? false);
            $this->need(! $enabled || $verified, 'enabled', 'This address has not been checked yet. Save without switching it on, add the DNS record, then switch it on.');
            $daily = AiCredits::units($data['daily_limit']);
            $monthly = AiCredits::units($data['monthly_limit']);
            [$mostDaily, $mostMonthly] = [config('ai_widget.workspace_daily_credits'), config('ai_widget.workspace_monthly_credits')];
            $this->need($daily >= AiCredits::units(1) && $daily <= AiCredits::units($mostDaily), 'daily_limit', 'Choose from 1 to '.$mostDaily.' credits a day.');
            $this->need($monthly >= $daily && $monthly <= AiCredits::units($mostMonthly), 'monthly_limit', 'Choose at least the daily cap and at most '.$mostMonthly.' credits a month.');
            $id ??= (string) Str::uuid();
            if (! empty($data['hours_enabled']) && ! empty($data['hours_schedule'])) {
                if (! Schedule::query()->where(['id' => (int) $data['hours_schedule'], 'workspace_id' => $a->workspace_id])->exists()) {
                    throw ValidationException::withMessages(['hours' => 'Choose hours saved in your account.']);
                }
                $hourValues = ['schedule_id' => (int) $data['hours_schedule'], 'offline_message' => trim((string) ($data['offline_message'] ?? '')) ?: null];
            } elseif (array_key_exists('hours_enabled', $data)) {
                $tz = (string) ($data['timezone'] ?? '');
                if ($data['hours_enabled'] && ! BusinessHours::validZone($tz)) {
                    throw ValidationException::withMessages(['timezone' => 'Choose the time zone your team works in.']);
                }
                $hours = BusinessHours::fromInput((bool) $data['hours_enabled'], (array) ($data['hours'] ?? []));
                $hourValues = ['schedule_id' => null, 'hours' => $hours === null ? null : json_encode($hours), 'timezone' => BusinessHours::validZone($tz) ? $tz : null,
                    'offline_message' => trim((string) ($data['offline_message'] ?? '')) ?: null];
            } else {
                $hourValues = [];
            }
            $bookingValues = array_key_exists('booking', $data) ? app(ChatBooking::class)->parse($a->workspace_id, $data['booking']) : [];
            $capValues = array_filter(['chat_ai_replies' => isset($data['chat_ai_replies']) ? (int) $data['chat_ai_replies'] : null,
                'visitor_hourly_replies' => isset($data['visitor_hourly_replies']) ? (int) $data['visitor_hourly_replies'] : null], fn ($v) => $v !== null);
            if ($old && (int) $old->monthly_limit !== $monthly) {
                // A new monthly cap gets fresh 80% and used-up emails.
                $capValues += ['budget_warned_for' => null, 'budget_out_for' => null];
            }
            $look = [];
            foreach (['title', 'subtitle', 'launcher_label'] as $field) {
                if (array_key_exists($field, $data)) {
                    $look[$field] = trim((string) $data[$field]) ?: null;
                }
            }
            if (array_key_exists('accent', $data)) {
                $look['accent'] = ! empty($data['own_colour']) && preg_match('/\A#[0-9a-f]{6}\z/i', (string) $data['accent']) ? strtolower($data['accent']) : null;
            }
            if (array_key_exists('fields', $data)) {
                $look['fields'] = json_encode($this->fields($data['fields'] ?? []), JSON_UNESCAPED_UNICODE);
            }
            $values = $look + $capValues + $bookingValues + $hourValues + ['assistant_id' => $a->id, 'workspace_id' => $a->workspace_id, 'name' => $data['name'], 'tenant_id' => $site?->getKey(), 'origin' => $origin, 'verification_token' => $sameOrigin ? $old->verification_token : Str::random(40), 'verified_at' => $verified, 'enabled' => $enabled, 'version' => $old ? $old->version + 1 : 1, 'greeting' => $data['greeting'], 'theme' => $data['theme'], 'position' => $data['position'], 'daily_limit' => $daily, 'monthly_limit' => $monthly, 'updated_at' => now(),
                'ai_replies' => (bool) ($data['ai_replies'] ?? $old->ai_replies ?? true), 'ask_name' => $data['ask_name'] ?? $old->ask_name ?? 'optional', 'ask_email' => $data['ask_email'] ?? $old->ask_email ?? 'optional', 'ask_phone' => $data['ask_phone'] ?? $old->ask_phone ?? 'off',
                'handover_message' => array_key_exists('handover_message', $data) ? (trim((string) $data['handover_message']) ?: null) : ($old->handover_message ?? null),
                'quick_replies' => json_encode(array_key_exists('quick_replies', $data) ? $this->quickReplies($data['quick_replies'] ?? []) : ($old ? WebChats::quickReplies($old) : WebChats::defaultQuickReplies()))];
            if ($old) {
                $this->db()->table('ai_deployments')->where('id', $id)->update($values);
            } else {
                $this->db()->table('ai_deployments')->insert($values + ['id' => $id, 'created_at' => now()]);
            }
            if (! empty($data['on_pages_shown']) || ($pagesOnly && ! $old)) {
                $this->showOnPages($a->workspace_id, $id, array_map('intval', $data['on_pages'] ?? []), $pagesOnly);
            }

            return $id;
        });
    }

    /**
     * Only where a chatbot shows and where it sends people to book (the Connect screen). Everything else about it stays.
     *
     * @param  list<int>  $pages
     */
    public function connect(User $user, string $id, ?string $site, array $pages, ?string $booking): void
    {
        $row = $this->db()->table('ai_deployments')->where('id', $id)->first();
        abort_if($row === null, 404);
        $a = $this->knowledge->assistant($user, (string) $row->assistant_id);
        $this->db()->transaction(function () use ($user, $a, $id, $site, $pages, $booking): void {
            $this->db()->table('workspaces')->where('id', $a->workspace_id)->lockForUpdate()->firstOrFail();
            $old = $this->db()->table('ai_deployments')->where('id', $id)->lockForUpdate()->firstOrFail();
            $to = $this->site($user, ['site' => $site], $old);
            $values = app(ChatBooking::class)->parse($a->workspace_id, $booking);
            // On a website somewhere else: that stays as it is until one of the own sites is chosen.
            $elsewhere = $old->tenant_id === null && $old->origin !== self::PAGES_ONLY && $old->verified_at !== null;
            if ($to !== null && (string) $to->getKey() !== (string) $old->tenant_id) {
                $this->need($this->plans->limit($a->workspace_id, 'ai.deployments') > 0, 'site', 'Your plan has no room for a chatbot. Change the plan to use one.');
                $values += ['tenant_id' => $to->getKey(), 'origin' => self::siteOrigin($to), 'verified_at' => now(), 'enabled' => true];
            } elseif ($to === null && ! $elsewhere && ($pages !== [] || $old->tenant_id !== null || $old->origin === self::PAGES_ONLY)) {
                // Without a site it lives on its booking pages; without those it rests until it gets a place again.
                $values += ['tenant_id' => null, 'origin' => self::PAGES_ONLY, 'verified_at' => now(), 'enabled' => $pages !== []];
            }
            $this->db()->table('ai_deployments')->where('id', $id)->update($values + ['version' => $old->version + 1, 'updated_at' => now()]);
            $this->showOnPages($a->workspace_id, $id, $pages, false);
        });
    }

    /** The booking pages this chatbot shows on. A page has one chatbot. @param list<int> $pages */
    private function showOnPages(string $workspace, string $id, array $pages, bool $pagesOnly): void
    {
        $this->need($pages !== [] || ! $pagesOnly, 'on_pages', 'Tick at least one booking page, or choose a site.');
        $found = BookingPage::query()->where('workspace_id', $workspace)->whereIn('id', $pages)->lockForUpdate()->get();
        $this->need($found->count() === count(array_unique($pages)), 'on_pages', 'Choose your own booking pages.');
        $taken = $found->first(fn (BookingPage $p) => $p->chat_deployment_id !== null && $p->chat_deployment_id !== $id);
        $this->need($taken === null, 'on_pages', '“'.$taken?->title.'” already shows another chatbot. Take that one off the page first.');
        BookingPage::query()->where('chat_deployment_id', $id)->whereNotIn('id', $pages)->update(['chat_deployment_id' => null]);
        BookingPage::query()->whereIn('id', $pages)->update(['chat_deployment_id' => $id]);
    }

    private function need(bool $fine, string $field, string $message): void
    {
        if (! $fine) {
            throw ValidationException::withMessages([$field => $message]);
        }
    }

    /**
     * What a save with these answers would refuse: field => messages. It is found by trying the save and taking it
     * back, so a form that only asks hears exactly what the save would say.
     *
     * @return array<string, list<string>>
     */
    public function refusals(User $user, string $assistant, array $data, ?string $id = null): array
    {
        $undo = new \RuntimeException('Only asked');
        try {
            $this->db()->transaction(function () use ($user, $assistant, $data, $id, $undo): void {
                $this->save($user, $assistant, $data, $id);
                throw $undo;
            });
        } catch (ValidationException $e) {
            return $e->errors();
        } catch (\RuntimeException $e) {
            if ($e !== $undo) {
                throw $e;
            }
        }

        return [];
    }

    /**
     * The own site a chatbot shows on, or null for any other website. Choosing a site needs the right to manage
     * it, and a site has one chatbot. Not sent = keep the current one.
     */
    private function site(User $user, array $data, ?object $old): ?Tenant
    {
        $current = $old->tenant_id ?? null;
        $wanted = array_key_exists('site', $data) ? ($data['site'] ?: null) : $current;
        if ($wanted === null || $wanted === 'pages') {
            return null;
        }
        // Locked, so two chatbots saved at once cannot both take the site.
        $site = Tenant::query()->where('status', 'active')->lockForUpdate()->find($wanted);
        if (! $site || ($wanted !== $current && ! $user->can('manage', $site))) {
            throw ValidationException::withMessages(['site' => 'Choose a site you manage.']);
        }
        $other = $this->db()->table('ai_deployments')->where('tenant_id', $wanted)->when($old, fn ($q) => $q->where('id', '!=', $old->id))->value('name');
        if ($other !== null) {
            throw ValidationException::withMessages(['site' => $site->store_name.' already shows the chatbot "'.$other.'". A site has one chatbot, so take that one off the site first.']);
        }

        return $site;
    }

    /** The address visitors' browsers report for one of our own sites. */
    public static function siteOrigin(Tenant $site): string
    {
        return rtrim($site->publicUrl(), '/');
    }

    /**
     * Visitors of our own booking pages: a chatbot put on one of them, or the one of a live site, because booking pages
     * opened from that site keep showing it (SiteConnections::pageChat).
     */
    private function onBookingPages(object $d, string $origin): bool
    {
        $here = request()->getHttpHost();
        // The same pages on a domain of their owner.
        $page = str_starts_with($origin, 'https://') && $this->tools->on('calendar') && $this->tools->on('connections') ? OwnAddress::pageAt((string) parse_url($origin, PHP_URL_HOST)) : null;
        if ($page !== null) {
            return $page->is_active && ($page->chat_deployment_id === $d->id || ($page->chat_deployment_id === null && $page->workspace_id === $d->workspace_id
                && ($d->tenant_id ?? null) && Tenant::query()->whereKey($d->tenant_id)->where('status', 'active')->exists()));
        }
        if (! in_array($origin, [rtrim((string) config('app.url'), '/'), request()->getScheme().'://'.$here, 'https://'.$here], true) || ! $this->tools->on('calendar') || ! $this->tools->on('connections')) {
            return false;
        }

        return BookingPage::query()->where(['chat_deployment_id' => $d->id, 'is_active' => true])->exists()
            || (($d->tenant_id ?? null) && Tenant::query()->whereKey($d->tenant_id)->where('status', 'active')->exists());
    }

    /** Takes a chatbot off a site and pauses it. Its settings and chats stay. */
    public function detach(Tenant $site): void
    {
        $this->db()->table('ai_deployments')->where('tenant_id', $site->getKey())
            ->update(['tenant_id' => null, 'enabled' => false, 'verified_at' => null, 'verification_token' => Str::random(40), 'version' => DB::raw('version + 1'), 'updated_at' => now()]);
    }

    /** Rows without a label are left out. A link must be a full https address (http only for local testing). */
    public function quickReplies(array $rows): array
    {
        $list = [];
        foreach (array_slice($rows, 0, 8) as $i => $row) {
            $label = trim((string) ($row['label'] ?? ''));
            if ($label === '') {
                continue;
            }
            $type = $row['type'] ?? 'message';
            $value = trim((string) ($row['value'] ?? ''));
            if ($type === 'message') {
                $value = $value !== '' ? $value : $label;
            } elseif ($type === 'link') {
                $scheme = parse_url($value, PHP_URL_SCHEME);
                $ok = filter_var($value, FILTER_VALIDATE_URL) && ($scheme === 'https' || ($scheme === 'http' && app()->environment('local', 'testing')));
                if (! $ok) {
                    throw ValidationException::withMessages(['quick_replies.'.$i.'.value' => 'Quick reply "'.$label.'" needs a full https:// address.']);
                }
            } else {
                $value = '';
            }
            $list[] = ['type' => $type, 'label' => $label, 'value' => $value];
        }

        return $list;
    }

    /** The owner's own contact questions, kept under short keys. Rows without a question are left out. */
    public function fields(array $rows): array
    {
        $list = [];
        foreach (array_slice($rows, 0, WebChats::MAX_FIELDS) as $i => $row) {
            $label = trim((string) ($row['label'] ?? ''));
            if ($label === '') {
                continue;
            }
            $options = array_values(array_unique(array_filter(array_map(fn ($o) => mb_substr(trim($o), 0, 80), explode(',', (string) ($row['options'] ?? ''))), 'strlen')));
            if (($row['type'] ?? 'text') === 'choice' && count($options) < 2) {
                throw ValidationException::withMessages(['fields.'.$i.'.options' => 'Give "'.$label.'" at least two choices, separated by commas.']);
            }
            $choice = ($row['type'] ?? 'text') === 'choice';
            $list['f'.(count($list) + 1)] = ['label' => $label, 'type' => $choice ? 'choice' : 'text', 'options' => $choice ? array_slice($options, 0, 12) : [], 'required' => ! empty($row['required'])];
        }

        return $list;
    }

    public function records(string $host): array
    {
        // DNS only: no URL fetching, redirects, or access to origin/private HTTP services.
        return dns_get_record('_studio-chat.'.$host, DNS_TXT) ?: [];
    }

    public function verify(User $user, string $assistant, string $id): void
    {
        $this->knowledge->assistant($user, $assistant);
        $d = $this->db()->table('ai_deployments')->where(['id' => $id, 'assistant_id' => $assistant])->firstOrFail();
        if (($d->tenant_id ?? null) || $d->origin === self::PAGES_ONLY) {
            return; // Its own site or booking page: verified when it was chosen.
        }
        $host = parse_url($d->origin, PHP_URL_HOST);
        $local = app()->environment('local', 'testing') && in_array($host, ['localhost', '127.0.0.1'], true);
        $expected = 'studio-chat='.$d->id.'.'.$d->verification_token;
        $verified = $local || collect($this->records($host))->contains(fn ($r) => ($r['txt'] ?? implode('', $r['entries'] ?? [])) === $expected);
        $this->need($verified, 'origin', 'The DNS record is not there yet. A new record can take up to an hour to show, so try again later.');
        $this->db()->table('ai_deployments')->where('id', $id)->where('origin', $d->origin)->where('verification_token', $d->verification_token)->update(['verified_at' => now(), 'updated_at' => now()]);
    }

    public function available(string $id, string $origin): object
    {
        abort_unless(config('ai_widget.enabled'), 503);
        abort_unless($this->tools->on('ai.chatbot'), 404);
        $d = $this->db()->table('ai_deployments')->where('id', $id)->where('enabled', true)->whereNotNull('verified_at')->firstOrFail();
        // Without the inbox nobody can answer, so a chatbot that only passes chats on has nothing to offer.
        abort_unless($d->ai_replies || $this->tools->on('inbox'), 404);
        if ($this->onBookingPages($d, $origin)) {
            $d->origin = $origin;
        } elseif ($d->origin === self::PAGES_ONLY) {
            abort(403);
        } elseif ($d->tenant_id ?? null) {
            abort_unless($this->tools->on('connections'), 404);
            // Follow the site itself, so the chatbot stops with the site and survives a change of its address.
            $site = Tenant::query()->where('status', 'active')->find($d->tenant_id);
            // https on the site's own host is always the site, also behind a proxy that hands us plain http.
            abort_unless($site && in_array($origin, [self::siteOrigin($site), 'https://'.$site->platform_host], true), 403);
            $d->origin = $origin;
        }
        abort_unless(hash_equals($d->origin, $origin), 403);
        $this->plans->sync($d->workspace_id);
        $eligible = $this->db()->table('ai_deployments')->where('workspace_id', $d->workspace_id)->orderBy('created_at')->orderBy('id')->limit($this->plans->limit($d->workspace_id, 'ai.deployments'))->pluck('id');
        abort_unless($eligible->contains($d->id) && $this->plans->limit($d->workspace_id, 'ai.storefront_chatbot') > 0, 403);
        $a = $this->db()->table('ai_assistants')->where('id', $d->assistant_id)->firstOrFail();
        // With the AI off, people answer every chat, so published knowledge is not needed.
        abort_unless($a->active && ! $a->suspended && ($a->active_release_id || ! $d->ai_replies), 403);

        return $d;
    }

    public function start(string $id, string $origin): array
    {
        $d = $this->available($id, $origin);
        $id = $this->openSession($d);

        return ['token' => Crypt::encryptString(json_encode(['session' => $id, 'deployment' => $d->id, 'origin' => $origin], JSON_THROW_ON_ERROR))];
    }

    /** A new visitor session for a live deployment; also used when a saved chat outlives its session. */
    public function openSession(object $d): string
    {
        return $this->db()->transaction(function () use ($d) {
            $this->db()->table('workspaces')->where('id', $d->workspace_id)->lockForUpdate()->firstOrFail();
            // Also bounds session-table growth from distributed clients.
            $sessions = $this->db()->table('ai_widget_sessions as s')->join('ai_deployments as d', 'd.id', '=', 's.deployment_id')->where('d.workspace_id', $d->workspace_id)->where('s.created_at', '>', now()->subHour())->count();
            abort_if($sessions >= 300, 429);
            $id = (string) Str::uuid();
            $this->db()->table('ai_widget_sessions')->insert(['id' => $id, 'deployment_id' => $d->id, 'deployment_version' => $d->version, 'expires_at' => now()->addMinutes(config('ai_widget.session_minutes')), 'created_at' => now()]);

            return $id;
        });
    }

    public function visitor(string $id, string $token): VisitorChatContext
    {
        try {
            $payload = json_decode(Crypt::decryptString($token), true, 16, JSON_THROW_ON_ERROR);
        } catch (\Exception) {
            abort(401);
        }
        abort_unless(($payload['deployment'] ?? null) === $id && is_string($payload['origin'] ?? null) && is_string($payload['session'] ?? null), 401);
        $d = $this->available($id, $payload['origin']);
        $s = $this->db()->table('ai_widget_sessions')->where(['id' => $payload['session'], 'deployment_id' => $id, 'deployment_version' => $d->version])->where('expires_at', '>', now())->first();
        abort_unless($s, 401);

        return new VisitorChatContext($d, $s, $this);
    }
}
