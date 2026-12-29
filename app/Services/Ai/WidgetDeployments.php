<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class WidgetDeployments
{
    use AiDatabase;

    public function __construct(private KnowledgeService $knowledge, private AiPlans $plans) {}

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
        $origin = $this->origin($data['origin']);

        return $this->db()->transaction(function () use ($a, $data, $id, $origin) {
            $this->db()->table('workspaces')->where('id', $a->workspace_id)->lockForUpdate()->firstOrFail();
            $limit = $this->plans->limit($a->workspace_id, 'ai.deployments');
            $old = $id ? $this->db()->table('ai_deployments')->where(['id' => $id, 'assistant_id' => $a->id])->firstOrFail() : null;
            $count = $this->db()->table('ai_deployments')->where('workspace_id', $a->workspace_id)->count();
            abort_unless(($old && empty($data['enabled'])) || ($limit > 0 && ($old || $count < $limit)), 422, 'Your plan has no deployment slots left. Remove an unused deployment or upgrade.');
            $sameOrigin = $old && $old->origin === $origin;
            $verified = $sameOrigin ? $old->verified_at : null;
            $enabled = (bool) ($data['enabled'] ?? false);
            abort_unless(! $enabled || $verified, 422, 'Save and verify the website origin before enabling visitor chat.');
            $daily = AiCredits::units($data['daily_limit']);
            $monthly = AiCredits::units($data['monthly_limit']);
            abort_unless($daily >= AiCredits::units(1) && $daily <= AiCredits::units(config('ai_widget.workspace_daily_credits')) && $monthly >= $daily && $monthly <= AiCredits::units(config('ai_widget.workspace_monthly_credits')), 422, 'Choose valid daily and monthly credit caps within the platform ceilings.');
            $id ??= (string) Str::uuid();
            if (array_key_exists('hours_enabled', $data)) {
                $tz = (string) ($data['timezone'] ?? '');
                if ($data['hours_enabled'] && ! BusinessHours::validZone($tz)) {
                    throw ValidationException::withMessages(['timezone' => 'Choose the time zone your team works in.']);
                }
                $hours = BusinessHours::fromInput((bool) $data['hours_enabled'], (array) ($data['hours'] ?? []));
                $hourValues = ['hours' => $hours === null ? null : json_encode($hours), 'timezone' => BusinessHours::validZone($tz) ? $tz : null,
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
            $values = $capValues + $bookingValues + $hourValues + ['assistant_id' => $a->id, 'workspace_id' => $a->workspace_id, 'name' => $data['name'], 'origin' => $origin, 'verification_token' => $sameOrigin ? $old->verification_token : Str::random(40), 'verified_at' => $verified, 'enabled' => $enabled, 'version' => $old ? $old->version + 1 : 1, 'greeting' => $data['greeting'], 'theme' => $data['theme'], 'position' => $data['position'], 'daily_limit' => $daily, 'monthly_limit' => $monthly, 'updated_at' => now(),
                'ai_replies' => (bool) ($data['ai_replies'] ?? $old->ai_replies ?? true), 'ask_name' => $data['ask_name'] ?? $old->ask_name ?? 'optional', 'ask_email' => $data['ask_email'] ?? $old->ask_email ?? 'optional',
                'handover_message' => array_key_exists('handover_message', $data) ? (trim((string) $data['handover_message']) ?: null) : ($old->handover_message ?? null),
                'quick_replies' => json_encode(array_key_exists('quick_replies', $data) ? $this->quickReplies($data['quick_replies'] ?? []) : ($old ? WebChats::quickReplies($old) : WebChats::defaultQuickReplies()))];
            if ($old) {
                $this->db()->table('ai_deployments')->where('id', $id)->update($values);
            } else {
                $this->db()->table('ai_deployments')->insert($values + ['id' => $id, 'created_at' => now()]);
            }

            return $id;
        });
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

    public function records(string $host): array
    {
        // DNS only: no URL fetching, redirects, or access to origin/private HTTP services.
        return dns_get_record('_studio-chat.'.$host, DNS_TXT) ?: [];
    }

    public function verify(User $user, string $assistant, string $id): void
    {
        $this->knowledge->assistant($user, $assistant);
        $d = $this->db()->table('ai_deployments')->where(['id' => $id, 'assistant_id' => $assistant])->firstOrFail();
        $host = parse_url($d->origin, PHP_URL_HOST);
        $local = app()->environment('local', 'testing') && in_array($host, ['localhost', '127.0.0.1'], true);
        $expected = 'studio-chat='.$d->id.'.'.$d->verification_token;
        $verified = $local || collect($this->records($host))->contains(fn ($r) => ($r['txt'] ?? implode('', $r['entries'] ?? [])) === $expected);
        abort_unless($verified, 422, 'DNS verification was not found. Add the TXT record shown and allow time for DNS propagation.');
        $this->db()->table('ai_deployments')->where('id', $id)->where('origin', $d->origin)->where('verification_token', $d->verification_token)->update(['verified_at' => now(), 'updated_at' => now()]);
    }

    public function available(string $id, string $origin): object
    {
        abort_unless(config('ai_widget.enabled'), 503);
        $d = $this->db()->table('ai_deployments')->where('id', $id)->where('enabled', true)->whereNotNull('verified_at')->firstOrFail();
        abort_unless(hash_equals($d->origin, $origin), 403);
        $this->plans->sync($d->workspace_id);
        $eligible = $this->db()->table('ai_deployments')->where('workspace_id', $d->workspace_id)->orderBy('created_at')->orderBy('id')->limit($this->plans->limit($d->workspace_id, 'ai.deployments'))->pluck('id');
        abort_unless($eligible->contains($d->id) && $this->plans->limit($d->workspace_id, 'ai.storefront_chatbot') > 0, 403);
        $a = $this->db()->table('ai_assistants')->where('id', $d->assistant_id)->firstOrFail();
        abort_unless($a->active && ! $a->suspended && $a->active_release_id, 403);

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
