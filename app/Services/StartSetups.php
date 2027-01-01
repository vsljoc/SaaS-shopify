<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Calendar\BookingPage;
use App\Models\Calendar\EventType;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Ai\AiPlans;
use App\Services\Ai\WidgetDeployments;
use App\Services\Calendar\CalendarSetup;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Ready-made setups: a booking page, a chatbot and a site for one kind of business, already connected. Every part can
 * be left out, and everything made here is an ordinary booking page, chatbot or site that can be changed afterwards.
 */
final class StartSetups
{
    /** What the site that is made next is to show. */
    public const SESSION = 'start_setup';

    /** kind of site, template, then the meeting: title, minutes, where */
    private const SETUPS = [
        'clinic' => ['name' => 'Clinic', 'icon' => 'plus', 'about' => 'Patients book a visit and ask about your hours and treatments.',
            'site' => 'makewebsite', 'template' => 'dynamic-business-professional', 'meeting' => ['Consultation', 20, 'in_person'],
            'bot' => 'Answer patients about opening hours, doctors, treatments and how to book. Never give medical advice: for that, offer a visit, and for anything urgent tell them to call the emergency number.'],
        'salon' => ['name' => 'Salon or spa', 'icon' => 'design', 'about' => 'Guests book a chair and see your services and prices.',
            'site' => 'makewebsite', 'template' => 'dynamic-creative-portfolio', 'meeting' => ['Appointment', 45, 'in_person'],
            'bot' => 'Answer guests about services, prices, opening hours and how to book or move an appointment.'],
        'coach' => ['name' => 'Coach or consultant', 'icon' => 'user', 'about' => 'People book a first call and learn how you work.',
            'site' => 'makewebsite', 'template' => 'dynamic-business-professional', 'meeting' => ['First call', 30, 'phone'],
            'bot' => 'Explain what is offered, who it is for and how a first call works. Offer a call when somebody is interested.'],
        'restaurant' => ['name' => 'Restaurant or café', 'icon' => 'clock', 'about' => 'Guests reserve a table and ask about the menu.',
            'site' => 'makewebsite', 'template' => 'dynamic-business-professional', 'meeting' => ['Table reservation', 90, 'in_person'],
            'bot' => 'Answer guests about the menu, opening hours, the address and how to reserve a table. For allergies, ask them to talk to the staff.'],
        'shop' => ['name' => 'Online shop', 'icon' => 'bag', 'about' => 'Shoppers buy online and ask about products and delivery.',
            'site' => 'makecommerce', 'template' => 'ecommerce-modern-store', 'meeting' => null,
            'bot' => 'Answer shoppers about products, delivery, payment and returns. When an order has a problem, hand the chat to the team.'],
    ];

    public function __construct(private readonly Accounts $accounts, private readonly CalendarSetup $calendar, private readonly AiPlans $plans,
        private readonly WidgetDeployments $chatbots, private readonly SiteConnections $connections, private readonly ToolSwitches $tools) {}

    /** @return array<string, array<string, mixed>> */
    public function all(): array
    {
        return self::SETUPS;
    }

    /** The parts of a setup that can be made now. @return list<string> */
    public function parts(User $user, array $setup): array
    {
        return array_values(array_filter([
            $setup['meeting'] && $this->tools->on('calendar') ? 'booking' : null,
            $this->tools->on('ai') && $this->tools->on('ai.chatbot') ? 'chatbot' : null,
            $user->can('provision-tenant') && $this->tools->on($setup['site'] === 'makecommerce' ? 'new.store' : 'new.website') ? 'site' : null,
        ]));
    }

    /**
     * Makes the booking page and the chatbot, all or nothing.
     *
     * @param  array{name: string, parts: list<string>, address?: ?string}  $data
     * @return array{page: ?int, bot: ?string, assistant: ?string}
     */
    public function make(User $user, string $key, array $data): array
    {
        $setup = self::SETUPS[$key];
        $parts = array_intersect($data['parts'], $this->parts($user, $setup));
        $account = $this->accounts->of($user);

        return DB::connection(config('tenancy.database.central_connection'))->transaction(function () use ($user, $setup, $data, $parts, $account): array {
            $page = in_array('booking', $parts, true) ? $this->bookingPage($user, $account, $setup, $data) : null;
            [$assistant, $bot] = in_array('chatbot', $parts, true) ? $this->chatbot($user, $account, $setup, $data['name'], $page) : [null, null];

            return ['page' => $page?->id, 'bot' => $bot, 'assistant' => $assistant];
        });
    }

    private function bookingPage(User $user, object $account, array $setup, array $data): BookingPage
    {
        [$title, $minutes, $where] = $setup['meeting'];
        try {
            $type = $this->calendar->saveEventType($user, $account, [
                'title' => $title, 'kind' => EventType::KIND_ONE_ON_ONE, 'hosts' => [$user->id], 'durations' => (string) $minutes, 'location' => $where,
                'location_details' => $where === 'in_person' ? ($data['address'] ?? null) : null, 'min_notice_minutes' => 240, 'max_advance_days' => 60,
                'buffer_before' => 0, 'buffer_after' => 0, 'max_reschedules' => 3, 'is_active' => true,
            ]);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(['parts' => 'The booking page: '.collect($e->errors())->flatten()->first()]);
        }
        $base = Str::limit(Str::slug($data['name']), 50, '') ?: 'book';
        $slug = strlen($base) < 3 ? $base.'-book' : $base;
        while (BookingPage::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.strtolower(Str::random(4));
        }

        return $this->calendar->savePage($account, ['slug' => $slug, 'title' => $data['name'], 'description' => null, 'is_active' => true, 'event_types' => [$type->id]]);
    }

    /** @return array{0: string, 1: ?string} the assistant, and the chatbot when it has a place already */
    private function chatbot(User $user, object $account, array $setup, string $name, ?BookingPage $page): array
    {
        $db = DB::connection(config('tenancy.database.central_connection'));
        $db->table('workspaces')->where('id', $account->id)->lockForUpdate()->first();
        $limit = $this->plans->limit($account->id, 'ai.assistants');
        if ($db->table('ai_assistants')->whereIn('workspace_id', app(\App\Services\Billing\PlanLimits::class)->group($account->id))->where('active', true)->count() >= $limit) {
            throw ValidationException::withMessages(['parts' => $limit === 0 ? 'A chatbot needs a plan. Leave it out, or choose a plan first.' : 'You have all the chatbots your plan allows. Leave it out, or change the plan.']);
        }
        $assistant = (string) Str::uuid();
        $db->table('ai_assistants')->insert(['id' => $assistant, 'workspace_id' => $account->id, 'name' => $name, 'language' => 'English', 'tone' => 'friendly', 'purpose' => $setup['bot'],
            'active' => true, 'created_by' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->plans->sync($account->id);
        if ($page === null) {
            return [$assistant, null];
        }
        try {
            return [$assistant, $this->chatbots->save($user, $assistant, [
                'name' => $name, 'site' => 'pages', 'on_pages' => [$page->id], 'on_pages_shown' => 1, 'booking' => 'page:'.$page->id, 'enabled' => true,
                'greeting' => 'Hello! How can I help you?', 'theme' => 'teal', 'position' => 'right', 'daily_limit' => '10', 'monthly_limit' => '100',
            ])];
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(['parts' => 'The chatbot: '.collect($e->errors())->flatten()->first()]);
        }
    }

    /** The site of the setup is being made: it will show the booking page and the chatbot by itself. */
    public function siteMade(Request $request, User $user, Tenant $site): void
    {
        if (! $request->hasSession() || ! is_array($made = $request->session()->pull(self::SESSION))) {
            return;
        }
        $page = empty($made['page']) ? null : BookingPage::query()->where(['id' => $made['page'], 'workspace_id' => $site->workspace_id])->first();
        $this->connections->prepare($user, $site, $page, $made['bot'] ?? null);
    }
}
