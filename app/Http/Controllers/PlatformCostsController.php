<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Billing\FeatureCatalog;
use App\Services\AuditLog;
use App\Services\Billing\PlanCosts;
use App\Services\Billing\Trials;
use App\Support\Rupees;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Platform console → Plans & add-ons → Costs & free trial: what things cost the platform, and what people can try. */
final class PlatformCostsController extends Controller
{
    /** Form field => label, hint. Percentages are typed like 18 or 2.36, all others in rupees. */
    public const FIELDS = [
        'account' => ['One customer', 'Emails, backups, support and their part of the server.'], 'site' => ['One site', 'Its part of the server.'],
        'gigabyte' => ['1 GB of pictures', 'With the smaller copies and the backup.'], 'seat' => ['One team member', ''],
        'credit' => ['One AI credit', 'The most you pay the AI provider for it.'], 'video_minute' => ['One video minute', 'For each person in the meeting.'],
        'marketplace' => ['One marketplace', 'Fetching orders and sending stock.'], 'order' => ['One marketplace order', ''],
        'gst' => ['GST inside your prices', 'In percent. 0 if you are not registered.'], 'gateway' => ['Payment fee', 'In percent, with the GST on it.'], 'dollar' => ['One US dollar', 'A little above today’s rate is safer.'],
    ];

    public const PERCENT = ['gst', 'gateway'];

    public function __construct(private readonly PlanCosts $costs, private readonly Trials $trials, private readonly AuditLog $audit) {}

    public function edit(): View
    {
        $terms = $this->trials->terms();
        $month = (int) $this->costs->month(array_diff_key($terms['caps'], ['ai.monthly_credits' => 0]));

        return view('billing.plans.costs', ['costs' => $this->costs->costs(), 'fields' => self::FIELDS, 'percent' => self::PERCENT, 'trial' => $terms, 'losses' => $this->costs->losses(), 'perDollar' => $this->costs->creditsPerDollar(),
            'trialCost' => intdiv($month * $terms['days'], 30) + $terms['caps']['ai.monthly_credits'] * $this->costs->costs()['credit']]);
    }

    public function costs(Request $r): RedirectResponse
    {
        $r->merge(array_map(static fn ($v) => Rupees::normalize($v), $r->only(array_keys(self::FIELDS))));
        $rules = $messages = [];
        foreach (self::FIELDS as $field => [$label]) {
            $percent = in_array($field, self::PERCENT, true);
            $rules[$field] = ['bail', 'required', 'string', 'regex:'.Rupees::PATTERN, ...($percent ? ['numeric', 'max:50'] : []), ...(in_array($field, ['credit', 'dollar'], true) ? ['numeric', 'gt:0'] : [])];
            $messages[$field.'.*'] = $label.': write a number like '.($percent ? '18 or 2.36, at most 50.' : '15 or 0.25.');
        }
        $data = $r->validateWithBag('costs', $rules, $messages);
        $this->costs->save(array_map(Rupees::toMinor(...), $data), (int) $r->user()->id);
        $this->audit->add('platform.costs', 'Changed what things cost the platform', user: $r->user());

        return redirect()->route('platform.plans.costs')->with('status', 'Costs saved. Every plan was checked against them.');
    }

    public function trial(Request $r): RedirectResponse
    {
        $caps = (array) $r->input('caps', []);
        foreach (array_keys(Trials::CAPS) as $key) {
            if (FeatureCatalog::unit($key) === FeatureCatalog::UNIT_BYTES) {
                $caps[$key] = FeatureCatalog::bytesFrom($caps[$key] ?? null);
            }
        }
        $r->merge(['caps' => $caps]);
        // Their keys have dots, which the validator reads as levels.
        $rules = ['on' => ['required', 'boolean'], 'days' => ['required', 'integer', 'min:1', 'max:90'], 'caps' => ['required', 'array', static function (string $at, mixed $value, \Closure $fail): void {
            foreach (array_keys(Trials::CAPS) as $key) {
                $least = in_array($key, ['staff.seats', 'sites.count'], true) ? 1 : 0;
                if (! isset($value[$key]) || filter_var($value[$key], FILTER_VALIDATE_INT, ['options' => ['min_range' => $least, 'max_range' => 10 ** 13]]) === false) {
                    $fail(FeatureCatalog::label($key).': write a whole number'.(FeatureCatalog::unit($key) === FeatureCatalog::UNIT_BYTES ? ' with its size, like 1 GB.' : ($least ? ', 1 at least.' : '.')));
                }
            }
        }]];
        $d = $r->validateWithBag('trial', $rules, ['days.*' => 'Days: write a number from 1 to 90.']);
        $this->trials->save((bool) $d['on'], (int) $d['days'], array_map('intval', $d['caps']), (int) $r->user()->id);
        $this->audit->add('platform.trial', ($d['on'] ? 'Free trial of '.$d['days'].' days' : 'Free trial switched off'), user: $r->user());

        return redirect()->to(route('platform.plans.costs').'#trial')->with('status', $d['on'] ? 'Saved. New trials run for '.$d['days'].' days. The smaller limits count for trials that run now, too.' : 'Saved. Nobody can start a trial now. Trials that run go on.');
    }
}
