<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Do the numbers agree: what we counted with what the provider counted, and the credits with their own history. */
final class AiBooks
{
    use AiDatabase;

    /** A provider rounds and closes its day at another hour, so a small difference is normal. */
    public const NORMAL = 2.0;

    /** @return list<array<string, mixed>> one line for each provider and model used in this month */
    public function month(string $month): array
    {
        [$from, $to] = [Carbon::parse($month.'-01', 'UTC'), Carbon::parse($month.'-01', 'UTC')->addMonth()];
        $lines = [];
        $ours = $this->db()->table('ai_attempts as t')->join('ai_models as m', 'm.id', '=', 't.model_id')->join('ai_credentials as c', 'c.id', '=', 'm.credential_id')
            ->where('t.created_at', '>=', $from)->where('t.created_at', '<', $to)->groupBy('c.provider', 'm.model')
            ->selectRaw('c.provider, m.model, count(*) as asked, coalesce(sum(t.input_tokens), 0) as input_tokens, coalesce(sum(t.output_tokens), 0) as output_tokens, sum(case when t.input_tokens is null then 1 else 0 end) as unknown')->get();
        foreach ($ours as $row) {
            $lines[$row->provider.'|'.$row->model] = ['provider' => $row->provider, 'model' => $row->model, 'asked' => (int) $row->asked, 'input' => (int) $row->input_tokens, 'output' => (int) $row->output_tokens, 'unknown' => (int) $row->unknown];
        }
        foreach ($this->db()->table('ai_embedding_use')->where('day', '>=', $from->toDateString())->where('day', '<', $to->toDateString())->groupBy('model')->selectRaw('model, sum(requests) as asked, sum(tokens) as tokens')->get() as $row) {
            $lines['openai|'.$row->model] = ['provider' => 'openai', 'model' => $row->model, 'asked' => (int) $row->asked, 'input' => (int) $row->tokens, 'output' => 0, 'unknown' => 0];
        }
        foreach ($this->db()->table('ai_bills')->where('month', $month)->get() as $bill) {
            $line = &$lines[$bill->provider.'|'.$bill->model];
            $line ??= ['provider' => $bill->provider, 'model' => $bill->model, 'asked' => 0, 'input' => 0, 'output' => 0, 'unknown' => 0];
            $line['bill'] = ['input' => (int) $bill->input_tokens, 'output' => (int) $bill->output_tokens];
            $line['off'] = max(self::off($line['input'], (int) $bill->input_tokens), self::off($line['output'], (int) $bill->output_tokens));
            unset($line);
        }
        ksort($lines);

        return array_values($lines);
    }

    /** How far apart two counts are, in percent of the provider's. */
    public static function off(int $ours, int $theirs): float
    {
        return $ours === $theirs ? 0.0 : round(abs($ours - $theirs) / max(1, $theirs) * 100, 1);
    }

    public function write(User $by, string $month, string $provider, string $model, int $input, int $output): void
    {
        $this->db()->table('ai_bills')->upsert([['month' => $month, 'provider' => $provider, 'model' => $model, 'input_tokens' => $input, 'output_tokens' => $output, 'user_id' => $by->id, 'created_at' => now(), 'updated_at' => now()]],
            ['month', 'provider', 'model'], ['input_tokens', 'output_tokens', 'user_id', 'updated_at']);
    }

    /** Credits of customers that do not follow from their own history. Empty when everything agrees. @return Collection<int, object> */
    public function wrong(): Collection
    {
        $sums = $this->db()->table('ai_ledger')->groupBy('account_id')->selectRaw('account_id, sum(delta) as total');

        return $this->db()->table('ai_accounts as a')->join('workspaces as w', 'w.id', '=', 'a.workspace_id')->join('users as u', 'u.id', '=', 'w.owner_id')->leftJoinSub($sums, 's', 's.account_id', '=', 'a.id')
            ->whereRaw('a.balance <> coalesce(s.total, 0)')->limit(50)->get(['u.name', 'a.balance', 's.total']);
    }

    /** Answers whose price is not the one in the history. */
    public function wrongAnswers(): int
    {
        return $this->db()->table('ai_requests as r')->where('r.status', 'completed')->where('r.created_at', '>=', now()->subDays(92))
            ->whereNotExists(fn ($q) => $q->from('ai_ledger as l')->whereColumn('l.reference', 'r.id')->where('l.kind', 'usage')->whereRaw('l.delta = -r.charged'))->count();
    }

    /** Credits customers paid with in this month, in units. */
    public function charged(string $month): int
    {
        $from = Carbon::parse($month.'-01', 'UTC');

        return (int) $this->db()->table('ai_requests')->where('status', 'completed')->where('created_at', '>=', $from)->where('created_at', '<', $from->copy()->addMonth())->sum('charged');
    }
}
