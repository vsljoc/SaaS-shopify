<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Repositories\PlatformSettingsRepository;
use App\Services\AuditLog;
use App\Services\Platform\DripMails;
use App\Services\Platform\MailServer;
use App\Support\Rupees;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/** Platform console → Mail: reminders that go out by themselves, the mail server, and what was sent. */
final class PlatformMailController extends Controller
{
    public function __construct(private readonly DripMails $mails, private readonly MailServer $server, private readonly AuditLog $audit) {}

    public function index(PlatformSettingsRepository $settings): View
    {
        $log = DB::connection(config('tenancy.database.central_connection'))->table('platform_mails');

        return view('platform.mail', [
            'set' => $this->mails->rules(), 'server' => $this->server->shown(), 'force' => $this->server->inForce(), 'changed' => $settings->lastChange(MailServer::SETTING),
            'sent' => (clone $log)->orderByDesc('id')->limit(50)->get(), 'counts' => (clone $log)->where('created_at', '>', now()->subDays(30))->groupBy('rule')->selectRaw('rule, count(*) as many')->pluck('many', 'rule'),
        ]);
    }

    public function rule(Request $r, string $rule): RedirectResponse
    {
        $about = DripMails::RULES[$rule];
        if (is_string($r->input('minimum'))) {
            $r->merge(['minimum' => Rupees::normalize($r->input('minimum'))]);
        }
        $words = static function (string $at, mixed $value, \Closure $fail): void {
            preg_match_all('/\{([^{}]*)\}/', (string) $value, $found);
            if ($wrong = array_diff($found[1], array_keys(DripMails::WORDS))) {
                $fail('We do not know {'.reset($wrong).'}. Use one of: '.implode(', ', array_map(static fn (string $w): string => '{'.$w.'}', array_keys(DripMails::WORDS))).'.');
            }
        };
        $d = $r->validateWithBag($rule, [
            'on' => ['required', 'boolean'],
            'days' => $about['days'] === null ? ['prohibited'] : ['required', 'string', 'max:40', 'regex:/\A\s*\d{1,2}(\s*,\s*\d{1,2}){0,5}\s*\z/'],
            'subject' => ['required', 'string', 'max:150', 'not_regex:/[\r\n]/', $words], 'body' => ['required', 'string', 'max:3000', $words],
            'minimum' => $rule === 'low_balance' ? ['required', 'string', 'regex:'.Rupees::PATTERN] : ['prohibited'],
        ], ['days.*' => 'Write days as numbers with commas, like 7, 3, 1.', 'subject.required' => 'Write a subject.', 'body.required' => 'Write what the mail says.', 'minimum.*' => 'Write an amount like 200.']);
        $days = null;
        if ($about['days'] !== null) {
            $days = array_values(array_unique(array_map('intval', explode(',', $d['days']))));
            if ($rule === 'trial_ended' ? false : in_array(0, $days, true)) {
                return $this->back($rule)->withErrors(['days' => 'Before the end, 1 day is the least.'], $rule)->withInput();
            }
            $rule === 'trial_ended' ? sort($days) : rsort($days);
        }
        $this->mails->saveRule($rule, ['on' => (bool) $d['on'], 'days' => $days, 'subject' => $d['subject'], 'body' => str_replace("\r\n", "\n", $d['body'])], isset($d['minimum']) ? Rupees::toMinor($d['minimum']) : null, (int) $r->user()->id);
        $this->audit->add('platform.mail', 'Changed the reminder “'.$about['title'].'”'.($d['on'] ? '' : ' (off)'), user: $r->user());

        return $this->back($rule)->with('status', '“'.$about['title'].'” is saved'.($d['on'] ? '.' : ' and switched off.'));
    }

    /** Sends the saved words to the platform owner, with made-up numbers. */
    public function example(Request $r, string $rule): RedirectResponse
    {
        try {
            $this->mails->sample($r->user(), $rule);
        } catch (TransportExceptionInterface $refused) {
            report($refused);

            return $this->back($rule)->withErrors(['subject' => 'The example could not be sent. Check the mail server below.'], $rule);
        }

        return $this->back($rule)->with('status', 'An example is on its way to '.$r->user()->email.'.');
    }

    public function server(Request $r): RedirectResponse
    {
        $need = Rule::requiredIf($r->boolean('on'));
        $d = $r->validateWithBag('server', [
            'on' => ['required', 'boolean'], 'host' => [$need, 'nullable', 'string', 'max:190', 'regex:/\A[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?\z/i'], 'port' => [$need, 'nullable', 'integer', 'between:1,65535'],
            'security' => ['required', Rule::in(['tls', 'ssl'])], 'username' => [$need, 'nullable', 'string', 'max:190'], 'password' => ['nullable', 'string', 'max:500'],
            'from_address' => [$need, 'nullable', 'email:rfc', 'max:190'], 'from_name' => [$need, 'nullable', 'string', 'max:100', 'not_regex:/[\r\n]/'],
        ], ['host.*' => 'Write the address of the mail server, like smtp.example.com.', 'port.*' => 'Write the port, usually 587 or 465.', 'username.required' => 'Write the user name of the mail account.',
            'from_address.*' => 'Write the address mails come from.', 'from_name.*' => 'Write the name people see as the sender.']);
        $d = array_map(static fn ($v) => $v ?? '', $d);
        $d['port'] = (int) ($d['port'] ?: 587);
        if ($why = $this->server->save($d, (int) $r->user()->id)) {
            return redirect()->to(route('platform.mail').'#server')->withErrors(['host' => $why], 'server')->withInput($r->except('password'));
        }
        $this->audit->add('platform.mail', $d['on'] ? 'Mail goes through '.$d['host'] : 'Mail goes through the server’s settings file', user: $r->user());

        return redirect()->to(route('platform.mail').'#server')->with('status', $d['on'] ? 'Saved. We signed in to '.$d['host'].', and all mail goes through it now.' : 'Saved. Mail goes through the settings file of the server.');
    }

    public function test(Request $r): RedirectResponse
    {
        $to = (string) $r->user()->email;
        try {
            Mail::raw('This is a test from '.config('platform.name').'. If you can read it, mail works.', static fn (Message $m) => $m->to($to)->subject('Test from '.config('platform.name')));
        } catch (TransportExceptionInterface $refused) {
            report($refused);

            return redirect()->to(route('platform.mail').'#server')->withErrors(['host' => 'The test could not be sent. Check the mail server.'], 'server');
        }

        return redirect()->to(route('platform.mail').'#server')->with('status', 'A test is on its way to '.$to.'. Look in the spam folder, too.');
    }

    private function back(string $rule): RedirectResponse
    {
        return redirect()->to(route('platform.mail').'#'.$rule);
    }
}
