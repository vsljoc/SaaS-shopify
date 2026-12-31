<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Calendar\BookingPayment;
use App\Services\Calendar\CalendarAccess;
use App\Services\Calendar\Payments\PaidBookings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The workspace's own payment account for paid bookings. Owners and admins only. */
final class CalendarPaymentsController extends Controller
{
    public function __construct(private readonly CalendarAccess $access, private readonly PaidBookings $payments) {}

    private function workspace(Request $r): object
    {
        $r->validate(['workspace' => ['nullable', 'uuid']]);
        $workspace = $this->access->workspace($r->user(), $r->input('workspace'));
        abort_unless($this->access->canManage($r->user(), $workspace), 403, 'Only the workspace owner and admins can manage payments.');

        return $workspace;
    }

    private function back(object $workspace): RedirectResponse
    {
        return redirect()->route('calendar.payments', ['workspace' => $workspace->id]);
    }

    public function index(Request $r): \Illuminate\Http\Response
    {
        $workspace = $this->workspace($r);
        $account = $this->payments->account($workspace->id);
        $recent = BookingPayment::query()->where('workspace_id', $workspace->id)->whereIn('status', BookingPayment::COLLECTED)
            ->with('booking:id,title,starts_at')->orderByDesc('paid_at')->limit(25)->get();

        return response()->view('calendar.payments', [
            'workspace' => $workspace, 'workspaces' => $this->access->workspaces($r->user()), 'manage' => true,
            'enabled' => $this->payments->enabled($workspace->id), 'account' => $account,
            'open' => $account && $this->payments->busy($account->id), 'needed' => $account && $this->payments->needed($account->id),
            'providers' => collect(PaidBookings::PROVIDERS)->map(fn ($label, $key) => ['label' => $label, 'fields' => PaidBookings::provider($key)->fields(), 'events' => PaidBookings::provider($key)->webhookEvents()])->all(),
            'webhookUrl' => route('calendar.payments.webhook', $workspace->id),
            'recent' => $recent,
            'failed' => BookingPayment::query()->where(['workspace_id' => $workspace->id, 'status' => BookingPayment::REFUND_FAILED])->with('booking:id,title')->get(),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function connect(Request $r): RedirectResponse
    {
        $workspace = $this->workspace($r);
        abort_unless($this->payments->enabled($workspace->id), 403, 'Paid bookings are not part of this workspace\'s plan.');
        $data = $r->validate([
            'provider' => ['required', Rule::in(array_keys(PaidBookings::PROVIDERS))],
            'secret_key' => ['nullable', 'string', 'max:255'], 'key_id' => ['nullable', 'string', 'max:100'],
            'key_secret' => ['nullable', 'string', 'max:255'], 'webhook_secret' => ['required', 'string', 'max:255'],
        ]);
        $this->payments->connect($workspace, $r->user(), $data['provider'], $data);

        return $this->back($workspace)->with('status', 'Payment account connected. Priced meeting types now take payments.');
    }

    public function toggle(Request $r): RedirectResponse
    {
        $workspace = $this->workspace($r);
        $on = $r->boolean('active');
        abort_if($on && ! $this->payments->enabled($workspace->id), 403, 'Paid bookings are not part of this workspace\'s plan.');
        $this->payments->setActive($workspace, $on);

        return $this->back($workspace)->with('status', $on ? 'Payments switched on.' : 'Payments switched off. Priced meeting types take no new bookings until you switch them on.');
    }

    public function remove(Request $r): RedirectResponse
    {
        $workspace = $this->workspace($r);
        $this->payments->remove($workspace);

        return $this->back($workspace)->with('status', 'Payment account removed. Its keys were deleted.');
    }

    public function retryRefund(Request $r, int $payment): RedirectResponse
    {
        $workspace = $this->workspace($r);
        $p = BookingPayment::query()->where(['id' => $payment, 'workspace_id' => $workspace->id])->firstOrFail();
        $this->payments->retryRefund($p);

        return back()->with('status', 'Trying the refund again.');
    }
}
