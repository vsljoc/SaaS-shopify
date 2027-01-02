<?php

namespace Tests\Feature;

use App\Http\Controllers\SiteLeadController;
use App\Mail\NewLead;
use App\Models\Tenant;
use App\Models\Tenant\SiteLead;
use App\Models\Tenant\SitePage;
use App\Models\User;
use App\Services\LeadService;
use App\Site\Leads\FormToken;
use App\Site\Sections\Registry;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Modules\Tanent\Jobs\ProvisionTenant;
use Modules\Tanent\Services\TenantServiceInterface;
use Tests\TestCase;

/**
 * Site forms and the Leads inbox (design/notes/LEADS.md): a visitor's message is checked against
 * the published section, kept in the site's schema and emailed to the owner, who reads, archives,
 * deletes and exports it. Same disposable PostgreSQL setup as PageBuilderTest.
 */
class LeadsTest extends TestCase
{
    private array $schemas = [];
    private User $owner;
    private string $diskRoot = '';

    protected function setUp(): void
    {
        parent::setUp();
        $database = getenv('PROVISIONING_TEST_DATABASE');
        if (! $database) {
            $this->markTestSkipped('Set PROVISIONING_TEST_DATABASE to opt into disposable PostgreSQL tests.');
        }
        $this->assertSame('pgsql', DB::getDefaultConnection());
        $this->assertStringEndsWith('_test', $database);
        $schema = 'provision_test_'.bin2hex(random_bytes(12));
        DB::statement('create schema '.$schema);
        $this->schemas[] = $schema;
        DB::statement('set search_path to '.$schema);
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]), Artisan::output());
        $this->owner = User::factory()->create([
            'role' => 'admin', 'email' => 'owner@studio.test', 'city' => 'A', 'state' => 'B', 'country' => 'C', 'postal_code' => '123456',
        ]);
        $this->diskRoot = storage_path('framework/testing/disks/leads-'.bin2hex(random_bytes(6)));
        config(['filesystems.disks.public.root' => $this->diskRoot]);
        Storage::forgetDisk('public');
        $this->withoutVite();
        $this->withoutDefer();
        Mail::fake();
        RateLimiter::clear('leads');
    }

    protected function tearDown(): void
    {
        try {
            tenancy()->end();
            foreach (array_reverse($this->schemas) as $schema) {
                DB::statement('drop schema if exists '.$schema.' cascade');
            }
            if ($this->diskRoot !== '') {
                File::deleteDirectory($this->diskRoot);
            }
        } finally {
            parent::tearDown();
        }
    }

    public function test_a_contact_form_message_is_kept_and_emailed_to_the_owner(): void
    {
        $site = $this->published('lead-studio');
        [$url, $form] = $this->form($site, '/');
        $this->assertStringContainsString('name="website"', $form['html'], 'the bot trap is on the form');
        $this->assertStringContainsString('name="message"', $form['html']);
        $this->assertStringNotContainsString('data-sf-inert', $form['html']);

        $this->travel(5)->seconds();
        $this->from($url)->post($form['action'], $this->visitor($form))
            ->assertRedirect('/#contact')->assertSessionHas('lead_sent', $form['section']);

        $lead = $this->inTenant($site, fn () => SiteLead::query()->sole());
        $this->assertSame('contact', $lead->kind);
        $this->assertSame('Asha Rao', $lead->name);
        $this->assertSame('asha@client.test', $lead->email);
        $this->assertSame("Two lines\nof a brief", $lead->message);
        $this->assertSame('new', $lead->status);
        $this->assertSame('/', $lead->source_url);
        $this->assertSame(64, strlen($lead->getAttributes()['ip_hash']));
        $this->assertNotSame('127.0.0.1', $lead->getAttributes()['ip_hash']);

        Mail::assertSent(NewLead::class, function (NewLead $mail) use ($site, $lead): bool {
            return $mail->hasTo('owner@studio.test') && $mail->hasReplyTo('asha@client.test')
                && str_starts_with($mail->inboxUrl, rtrim((string) config('app.url'), '/').'/sites/'.$site->id.'/leads/'.$lead->id);
        });

        // Back on the page the visitor sees the thank-you instead of the form.
        $this->get('http://'.$site->platform_host.'/')->assertOk();
        $this->withSession(['lead_sent' => $form['section']])->get('http://'.$site->platform_host.'/')
            ->assertSee('We will reply within two working days.')->assertDontSee('name="website"', false);
    }

    public function test_fetch_gets_json_and_mistakes_come_back_per_field(): void
    {
        $site = $this->published('lead-json');
        [, $form] = $this->form($site, '/');
        $this->travel(5)->seconds();

        $this->postJson($form['action'], ['name' => '', 'email' => 'not-an-email', 'message' => ''] + $this->token($form))
            ->assertStatus(422)->assertJsonValidationErrors(['name', 'email', 'message']);
        $this->postJson($form['action'], $this->visitor($form, ['phone' => 'call me maybe']))
            ->assertStatus(422)->assertJsonValidationErrors(['phone']);
        $this->postJson($form['action'], $this->visitor($form))
            ->assertOk()->assertJson(['ok' => true, 'message' => 'Thank you! We will reply within two working days.']);
        $this->assertSame(1, $this->leads($site));

        // Without script the errors come back in the form's own bag, with what was typed.
        $this->from('http://'.$site->platform_host.'/contact')->post($form['action'], ['name' => 'Asha', 'email' => 'bad'] + $this->token($form))
            ->assertRedirect('/contact#contact')->assertSessionHasErrors(['email'], null, 'lead_'.$form['section'])
            ->assertSessionHasInput('name', 'Asha');
    }

    public function test_bots_and_repeats_get_a_thank_you_but_nothing_is_kept(): void
    {
        $site = $this->published('lead-bots');
        [, $form] = $this->form($site, '/');

        // Sent before a person could have typed anything.
        $this->postJson($form['action'], $this->visitor($form))->assertOk();
        $this->travel(5)->seconds();
        // The hidden field a person never sees.
        $this->postJson($form['action'], $this->visitor($form, ['website' => 'https://spam.test']))->assertOk();
        // No token, or a forged one.
        $this->postJson($form['action'], ['_t' => null] + $this->visitor($form))->assertOk();
        $this->postJson($form['action'], ['_t' => 'forged'] + $this->visitor($form))->assertOk();
        $this->assertSame(0, $this->leads($site));
        Mail::assertNothingSent();

        $this->travel(61)->seconds(); // past the route's 5 a minute
        $this->postJson($form['action'], $this->visitor($form))->assertOk();
        $this->postJson($form['action'], $this->visitor($form))->assertOk();
        $this->assertSame(1, $this->leads($site), 'a double click is one message');
        Mail::assertSentCount(1);

        // The same words about two different things are two messages, and the owner sees about what.
        $this->travel(61)->seconds();
        foreach (['Garden flat, Baner', 'Corner plot', 'Corner plot'] as $about) {
            $this->postJson($form['action'], $this->visitor($form, ['about' => $about]))->assertOk();
        }
        $this->assertSame(3, $this->leads($site));
        $this->assertSame(['Corner plot', 'Garden flat, Baner'], $this->inTenant($site, fn () => SiteLead::query()->get()->pluck('fields')->map(fn ($f) => $f['Asked about'] ?? null)->filter()->sort()->values()->all()));
    }

    /** @return array{0: array, 1: array<string, string>, 2: string} the section, question type => input name, the address it posts to */
    private function customForm(Tenant $site, array $settings = []): array
    {
        $section = app(Registry::class)->make('custom-form');
        $section['settings'] = ['heading' => 'Apply to join'] + $settings + $section['settings'];
        $section['blocks'] = [];
        foreach ([
            ['name', ['label' => 'Your name', 'required' => true]], ['email', ['label' => 'Email', 'required' => false]],
            ['choice', ['label' => 'Which batch?', 'options' => "Morning\nEvening", 'show' => 'buttons', 'required' => true]],
            ['several', ['label' => 'Topics', 'options' => "Yoga\nDiet\nSleep"]], ['number', ['label' => 'Age']],
            ['date', ['label' => 'Start on']], ['long', ['label' => 'अपने बारे में बताइए']], ['short', ['label' => 'Age']],
            ['agree', ['label' => 'I agree to the rules', 'required' => true]], ['photo', ['label' => 'Your photo']],
        ] as [$type, $s]) {
            $section['blocks'][] = ['id' => Registry::newId(), 'type' => $type, 'settings' => $s];
        }
        $home = $this->inTenant($site, fn () => SitePage::query()->where('kind', 'home')->sole());
        // In the middle of the page, not only at its end.
        $this->editor($site, $home->id, [$home->published[0], $section, ...array_slice($home->published, 1)]);

        return [$section, collect($section['blocks'])->mapWithKeys(fn ($b) => [$b['type'] => 'f_'.$b['id']])->all(), 'http://'.$site->platform_host.'/forms/'.$home->id.'/'.$section['id']];
    }

    private function answers(array $f, array $over = []): array
    {
        $answers = ['name' => 'Asha Rao', 'email' => 'asha@client.test', 'choice' => 'Evening', 'several' => ['Sleep', 'Yoga'], 'number' => '31',
            'date' => '2027-03-04', 'long' => "Line one\nनमस्ते | <b>two</b>", 'short' => 'again', 'agree' => '1'];
        $out = ['_t' => FormToken::issue()];
        foreach (array_replace($answers, $over) as $type => $value) {
            $out[$f[$type]] = $value;
        }

        return $out;
    }

    public function test_a_custom_form_asks_the_owners_questions_and_keeps_the_answers_in_order(): void
    {
        $site = $this->published('lead-custom');
        $this->assertSame('Questions', app(Registry::class)->get('custom-form')->toArray()['block_list'], 'one list in the editor, in the form\'s order');
        $this->assertNull(app(Registry::class)->get('contact')->toArray()['block_list']);
        [$section, $f, $action] = $this->customForm($site);
        $page = $this->get('http://'.$site->platform_host.'/')->assertOk()->assertSee('Apply to join')->assertSee('Which batch?')->assertSee('अपने बारे में बताइए')
            ->assertSee('enctype="multipart/form-data"', false);
        foreach ($f as $name) {
            $page->assertSee('name="'.$name, false);
        }
        $good = $this->answers($f);
        $this->travel(5)->seconds();

        $wrong = ['name' => '', 'email' => 'bad', 'choice' => 'Night', 'number' => 'many', 'agree' => null];
        $bad = ['_t' => $good['_t']] + $this->answers($f, $wrong + ['several' => ['Money']]);
        $this->postJson($action, $bad)->assertStatus(422)->assertJsonValidationErrors([$f['name'], $f['email'], $f['choice'], $f['several'].'.0', $f['number'], $f['agree']]);
        // Without script the page comes back with the errors and what was typed.
        $url = 'http://'.$site->platform_host.'/';
        $this->from($url)->post($action, $bad)->assertSessionHasErrors([$f['email']], null, 'lead_'.$section['id'])->assertSessionHasInput($f['email'], 'bad');

        $this->travel(61)->seconds();
        $this->postJson($action, $good)->assertOk()->assertJson(['ok' => true]);
        $this->postJson($action, $good)->assertOk();
        $lead = $this->inTenant($site, fn () => SiteLead::query()->sole());
        $this->assertSame(['form', 'Apply to join', 'Asha Rao', 'asha@client.test'], [$lead->kind, $lead->form_title, $lead->name, $lead->email]);
        $this->assertSame(['Which batch?' => 'Evening', 'Topics' => 'Yoga, Sleep', 'Age' => '31', 'Start on' => '4 Mar 2027', 'अपने बारे में बताइए' => "Line one\nनमस्ते | two", 'Age (2)' => 'again', 'I agree to the rules' => 'Yes'], $lead->fields);
        Mail::assertSent(NewLead::class, fn (NewLead $mail) => $mail->hasTo('owner@studio.test') && str_contains($mail->render(), 'Yoga, Sleep'));

        $this->actingAs($this->owner);
        $this->get('http://127.0.0.1'.route('sites.leads.show', [$site->id, $lead->id], false))->assertOk()->assertSee('Answers')->assertSeeInOrder(['Which batch?', 'Topics', 'Start on', 'नमस्ते']);
        $this->get('http://127.0.0.1'.route('sites.leads', [$site->id, 'kind' => 'form', 'q' => 'नमस्ते'], false))->assertOk()->assertSee('Asha Rao');
        $this->get('http://127.0.0.1'.route('sites.leads', [$site->id, 'q' => 'apply to'], false))->assertOk()->assertSee('Asha Rao');
    }

    public function test_the_owner_chooses_where_messages_go(): void
    {
        $site = $this->published('lead-where');
        [, $f, $action] = $this->customForm($site, ['deliver' => 'inbox']);
        $good = $this->answers($f);
        $this->travel(5)->seconds();
        $this->postJson($action, $good)->assertOk();
        $this->assertSame(1, $this->leads($site));
        Mail::assertNothingSent();

        // Only email: sent once, with the picture, and nothing is kept, not even the file.
        [, $f, $action] = $this->customForm($site, ['deliver' => 'email', 'notify_email' => 'team@studio.test']);
        $good = ['_t' => $good['_t'], $f['photo'] => UploadedFile::fake()->image('me.jpg', 400, 400)] + $this->answers($f);
        $this->post($action, $good, ['Accept' => 'application/json'])->assertOk();
        $this->post($action, $good, ['Accept' => 'application/json'])->assertOk();
        $this->assertSame(1, $this->leads($site));
        Mail::assertSentCount(1);
        Mail::assertSent(NewLead::class, fn (NewLead $mail) => $mail->hasTo('team@studio.test') && $mail->inboxUrl === null && count($mail->attachments()) === 1 && ! is_file($mail->photoPath));

        // The email cannot be sent: the message is kept instead of lost.
        \App\Models\SiteEmailSetting::query()->updateOrCreate(['tenant_id' => $site->id], ['enabled' => false, 'mailer' => 'platform']);
        $this->postJson($action, ['_t' => $good['_t']] + $this->answers($f, ['name' => 'Second person']))->assertOk();
        $this->assertSame(2, $this->leads($site));
        Mail::assertSentCount(1);
    }

    public function test_only_a_published_form_section_takes_messages(): void
    {
        $site = $this->published('lead-scope');
        [, $form] = $this->form($site, '/');
        $this->travel(5)->seconds();
        $home = $this->inTenant($site, fn () => SitePage::query()->where('kind', 'home')->sole());
        $hero = collect($home->published)->firstWhere('type', 'hero');
        $host = 'http://'.$site->platform_host;

        $this->postJson($host.'/forms/'.$home->id.'/'.$hero['id'], $this->visitor($form))->assertNotFound();
        $this->postJson($host.'/forms/'.$home->id.'/sdoesnotexist', $this->visitor($form))->assertNotFound();
        $this->postJson($host.'/forms/999999/'.$form['section'], $this->visitor($form))->assertNotFound();

        // A form the owner switched off (saved and published) no longer takes messages.
        $sections = array_map(function (array $s) use ($form): array {
            if ($s['id'] === $form['section']) {
                $s['settings']['form'] = false;
            }

            return $s;
        }, $home->published);
        $this->editor($site, $home->id, $sections);
        $this->postJson($form['action'], $this->visitor($form))->assertNotFound();
        $this->get($host.'/')->assertOk()->assertDontSee('name="website"', false)->assertSee('mailto:', false);
        $this->assertSame(0, $this->leads($site));
    }

    public function test_sign_up_and_stay_enquiry_forms_keep_their_own_details(): void
    {
        $site = $this->published('lead-forms');
        $home = $this->inTenant($site, fn () => SitePage::query()->where('kind', 'home')->sole());
        $registry = app(Registry::class);
        $signup = $registry->make('signup');
        $signup['settings']['notify_email'] = 'list@studio.test';
        $enquiry = $registry->make('stay-enquiry');
        $enquiry['settings']['email'] = 'stays@studio.test';
        $this->editor($site, $home->id, array_merge($home->published, [$signup, $enquiry]));

        [, $form] = $this->form($site, '/', $signup['id']);
        $this->assertStringNotContainsString('name="name"', $form['html'], 'sign-up asks for an email only');
        $this->travel(5)->seconds();
        $this->postJson($form['action'], ['email' => 'Fan@Mail.test'] + $this->token($form))->assertOk()
            ->assertJsonPath('message', 'You are on the list. Thank you!');
        Mail::assertSent(NewLead::class, fn (NewLead $m) => $m->hasTo('list@studio.test') && $m->kind === 'signup');

        // The enquiry form shows once a stay was searched, and carries the search.
        $this->get('http://'.$site->platform_host.'/')->assertDontSee('sf-enquiry__form', false);
        $query = '?destination=Goa&check_in='.now('Asia/Kolkata')->addDays(3)->format('Y-m-d').'&check_out='.now('Asia/Kolkata')->addDays(5)->format('Y-m-d').'&guests=3&rooms=1';
        [, $stay] = $this->form($site, '/'.$query, $enquiry['id']);
        $this->assertStringContainsString('<input type="hidden" name="destination" value="Goa">', $stay['html']);
        $this->travel(5)->seconds();
        $this->postJson($stay['action'], $this->visitor($stay, ['message' => '']) + ['destination' => 'Goa', 'check_in' => now('Asia/Kolkata')->addDays(3)->format('Y-m-d'), 'check_out' => now('Asia/Kolkata')->addDays(5)->format('Y-m-d'), 'guests' => '3', 'rooms' => '1'])
            ->assertOk();

        $leads = $this->inTenant($site, fn () => SiteLead::query()->orderBy('id')->get());
        $this->assertSame(['signup', 'enquiry'], $leads->pluck('kind')->all());
        $this->assertSame('fan@mail.test', $leads[0]->email);
        $this->assertSame('Goa', $leads[1]->fields['Where']);
        $this->assertSame('3 guests, 1 room', $leads[1]->fields['Who']);
        $this->assertStringContainsString('2 nights', $leads[1]->fields['When']);
        Mail::assertSent(NewLead::class, fn (NewLead $m) => $m->hasTo('stays@studio.test') && $m->kind === 'enquiry' && $m->fields['Where'] === 'Goa');
    }

    public function test_a_busy_site_stops_taking_messages_for_a_while(): void
    {
        $site = $this->published('lead-busy');
        [, $form] = $this->form($site, '/');
        $this->travel(5)->seconds();
        for ($i = 0; $i < LeadService::SITE_PER_HOUR; $i++) {
            RateLimiter::hit('leads:'.$site->id, 3600);
        }
        $this->postJson($form['action'], $this->visitor($form))->assertStatus(422)->assertJsonValidationErrors(['form']);
        $this->assertSame(0, $this->leads($site));
    }

    public function test_the_owner_reads_archives_exports_and_deletes_messages(): void
    {
        $site = $this->published('lead-inbox');
        [, $form] = $this->form($site, '/');
        $this->travel(5)->seconds();
        $this->postJson($form['action'], $this->visitor($form))->assertOk();
        $this->postJson($form['action'], $this->visitor($form, ['name' => '=HYPERLINK("http://x.test")', 'email' => 'second@client.test', 'message' => 'Second note']))->assertOk();
        [$first, $second] = $this->inTenant($site, fn () => SiteLead::query()->orderBy('id')->get()->all());
        $base = 'http://127.0.0.1/sites/'.$site->id.'/leads';

        $this->actingAs($this->owner);
        $this->get($base)->assertOk()->assertSee('Asha Rao')->assertSee('Second note')
            ->assertSee('2<span class="sr-only"> new messages</span>', false);
        $this->get($base.'?q=second')->assertOk()->assertSee('Second note')->assertDontSee('Asha Rao');
        $this->get($base.'/'.$first->id)->assertOk()->assertSee('Two lines')
            ->assertSee('mailto:asha@client.test?subject=', false);
        $this->assertSame('read', $this->inTenant($site, fn () => SiteLead::query()->find($first->id)->status));

        $this->patch($base.'/'.$first->id.'/status', ['status' => 'archived'])->assertRedirect($base);
        $this->get($base)->assertDontSee('Asha Rao');
        $this->get($base.'?status=archived')->assertSee('Asha Rao');

        $csv = $this->get($base.'/export?status=archived')->assertOk()->streamedContent();
        $this->assertStringContainsString('Asha Rao', $csv);
        $this->assertStringNotContainsString('second@client.test', $csv);
        $all = $this->get($base.'/export?status=new')->streamedContent();
        $this->assertStringContainsString("'=HYPERLINK", $all, 'formulas are written as text');

        $this->delete($base.'/'.$second->id)->assertRedirect($base);
        $this->assertSame(1, $this->leads($site));

        // Someone who does not manage the site sees nothing.
        $stranger = User::factory()->create(['role' => 'customer_owner', 'city' => 'A', 'state' => 'B', 'country' => 'C', 'postal_code' => '123456']);
        $this->actingAs($stranger);
        $this->get($base)->assertForbidden();
        $this->get($base.'/'.$first->id)->assertForbidden();
        $this->get($base.'/export')->assertForbidden();
        $this->delete($base.'/'.$first->id)->assertForbidden();
        $this->assertSame(1, $this->leads($site));
    }

    public function test_sites_made_before_forms_keep_their_contact_band_and_demos_never_send(): void
    {
        // A Contact section saved without the new fields: the form stays off.
        $site = $this->published('lead-old');
        $home = $this->inTenant($site, fn () => SitePage::query()->where('kind', 'home')->sole());
        $sections = array_map(function (array $s): array {
            if ($s['type'] === 'contact') {
                unset($s['settings']['form'], $s['settings']['submit_label'], $s['settings']['success_text']);
            }

            return $s;
        }, $home->published);
        $this->editor($site, $home->id, $sections);
        $this->get('http://'.$site->platform_host.'/')->assertOk()->assertDontSee('data-sf-lead-form', false);

        // Template demos and the owner's draft preview show the form, but it posts nowhere.
        $this->actingAs($this->owner);
        $demo = $this->get('http://127.0.0.1/templates/dynamic-business-professional/preview')->assertOk()->getContent();
        $this->assertStringContainsString('data-sf-lead-form', $demo);
        $this->assertStringContainsString('data-sf-inert', $demo);
        $this->assertStringNotContainsString('/forms/', $demo);
    }

    public function test_an_owner_who_calls_back_can_make_the_phone_number_required(): void
    {
        $site = $this->published('lead-phone');
        $home = $this->inTenant($site, fn () => SitePage::query()->where('kind', 'home')->sole());
        $sections = array_map(function (array $s): array {
            if ($s['type'] === 'contact') {
                $s['settings']['form_phone'] = true;
                $s['settings']['form_phone_required'] = true;
            }

            return $s;
        }, $home->published);
        $this->editor($site, $home->id, $sections);
        [, $form] = $this->form($site, '/');
        $this->assertMatchesRegularExpression('/<input[^>]*name="phone"[^>]*\srequired/', $form['html']);
        $this->travel(5)->seconds();

        $this->postJson($form['action'], $this->visitor($form, ['phone' => '']))
            ->assertStatus(422)->assertJsonValidationErrors(['phone']);
        $this->assertSame(0, $this->leads($site));
        $this->postJson($form['action'], $this->visitor($form))->assertOk();
        $this->assertSame(1, $this->leads($site));
    }

    public function test_a_custom_order_photo_reaches_only_the_owner(): void
    {
        $site = $this->published('lead-photo');
        $home = $this->inTenant($site, fn () => SitePage::query()->where('kind', 'home')->sole());
        $sections = array_map(function (array $s): array {
            if ($s['type'] === 'contact') {
                $s['settings']['form_photo'] = true;
                $s['settings']['form_photo_label'] = 'Photo to paint from';
                $s['settings']['form_choices'] = "Oil portrait\nCharcoal sketch";
                $s['settings']['form_choices2'] = "One face\nTwo faces";
                $s['settings']['form_choice2_label'] = 'Faces';
                $s['settings']['form_date'] = true;
            }

            return $s;
        }, $home->published);
        $this->editor($site, $home->id, $sections);
        [, $form] = $this->form($site, '/');
        $this->assertStringContainsString('enctype="multipart/form-data"', $form['html']);
        $this->assertStringContainsString('Photo to paint from', $form['html']);
        $this->travel(5)->seconds();

        $this->postJson($form['action'], $this->visitor($form, ['photo' => \Illuminate\Http\UploadedFile::fake()->create('notes.pdf', 20, 'application/pdf')]))
            ->assertStatus(422)->assertJsonValidationErrors(['photo']);
        $this->postJson($form['action'], $this->visitor($form, ['service' => 'Watercolour']))
            ->assertStatus(422)->assertJsonValidationErrors(['service']);
        $this->postJson($form['action'], $this->visitor($form, [
            'photo' => \Illuminate\Http\UploadedFile::fake()->image('family.jpg', 900, 700),
            'service' => 'Oil portrait', 'option' => 'Two faces', 'date' => now()->addMonth()->format('Y-m-d'),
        ]))->assertOk();

        $lead = $this->inTenant($site, fn () => SiteLead::query()->sole());
        $this->assertStringStartsWith('leads/', $lead->attachment);
        $this->assertSame('Oil portrait', $lead->fields['What are you looking for?']);
        $this->assertSame('Two faces', $lead->fields['Faces']);
        $this->assertTrue($this->inTenant($site, fn () => \Illuminate\Support\Facades\Storage::disk('local')->exists($lead->attachment)), 'kept on the private disk');
        $this->assertFalse(\Illuminate\Support\Facades\Storage::disk('public')->exists($lead->attachment), 'never on the public disk');
        Mail::assertSent(NewLead::class, fn (NewLead $m) => $m->hasPhoto);

        $url = 'http://127.0.0.1/sites/'.$site->id.'/leads/'.$lead->id;
        $this->actingAs($this->owner);
        $this->get($url)->assertOk()->assertSee($url.'/photo', false)->assertSee('Download the photo');
        $photo = $this->get($url.'/photo')->assertOk();
        $this->assertStringStartsWith('image/', (string) $photo->headers->get('content-type'));
        $this->assertStringContainsString('attachment;', (string) $this->get($url.'/photo?download=1')->headers->get('content-disposition'));

        $stranger = User::factory()->create(['role' => 'customer_owner', 'city' => 'A', 'state' => 'B', 'country' => 'C', 'postal_code' => '123456']);
        $this->actingAs($stranger)->get($url.'/photo')->assertForbidden();

        $this->actingAs($this->owner)->delete($url)->assertRedirect();
        $this->assertFalse($this->inTenant($site, fn () => \Illuminate\Support\Facades\Storage::disk('local')->exists($lead->attachment)), 'deleting the message deletes the photo');
    }

    public function test_visitor_text_stays_plain_in_the_owner_email(): void
    {
        $this->assertSame('\\[click\\]\\(https://x\\.test\\)', NewLead::plain('[click](https://x.test)'));
        $mail = new NewLead('Studio', 'contact', 'Start a project', '[Win](https://evil.test)', 'a@b.test', '', "**bold**\n<script>", ['Where' => 'Goa'], '/', 'https://app.test/sites/x/leads/1');
        $html = $mail->render();
        $this->assertStringNotContainsString('href="https://evil.test"', $html);
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('<strong>bold</strong>', $html);
        $this->assertSame("'=1+1", SiteLeadController::cell('=1+1'));
        $this->assertSame('plain', SiteLeadController::cell('plain'));
        $this->assertNull(FormToken::age('nope'));
        $this->assertSame(0, FormToken::age(FormToken::issue()));
    }

    // ── helpers ────────────────────────────────────────────────────────────────────────────

    /** A Business Professional site, published, whose Contact sections have their form on. */
    private function published(string $slug): Tenant
    {
        $tenant = app(TenantServiceInterface::class)->createTenant($this->owner, [
            'store_name' => 'Studio', 'domain' => $slug, 'template_key' => 'dynamic-business-professional',
        ], 'dynamic_website');
        $this->schemas[] = $tenant->schema_name;
        (new ProvisionTenant($tenant->id))->handle();
        $site = Tenant::query()->findOrFail($tenant->id);
        $this->actingAs($this->owner)->postJson('http://127.0.0.1/sites/'.$site->id.'/editor/publish')->assertOk();
        auth()->logout();

        return $site;
    }

    /** Saves a page's sections in the editor and publishes them. */
    private function editor(Tenant $site, int $pageId, array $sections): void
    {
        $base = 'http://127.0.0.1/sites/'.$site->id.'/editor';
        $this->actingAs($this->owner);
        $this->putJson($base.'/pages/'.$pageId, ['sections' => array_values($sections)])->assertOk();
        $this->postJson($base.'/publish')->assertOk();
        auth()->logout();
    }

    /**
     * The first live form on a page (or the one of $sectionId): its action, section id, token and markup.
     *
     * @return array{0: string, 1: array{action: string, section: string, token: string, html: string}}
     */
    private function form(Tenant $site, string $path, ?string $sectionId = null): array
    {
        $url = 'http://'.$site->platform_host.$path;
        $html = $this->get($url)->assertOk()->getContent();
        preg_match_all('#<form class="sf-lead__form[^"]*" method="post" action="(/forms/\d+/([A-Za-z0-9_-]+))".*?</form>#s', $html, $forms, PREG_SET_ORDER);
        $this->assertNotEmpty($forms, 'a live form on '.$path);
        foreach ($forms as $f) {
            if ($sectionId === null || $f[2] === $sectionId) {
                $this->assertSame(1, preg_match('/name="_t" value="([^"]+)"/', $f[0], $t));

                return [$url, ['action' => 'http://'.$site->platform_host.$f[1], 'section' => $f[2], 'token' => html_entity_decode($t[1]), 'html' => $f[0]]];
            }
        }
        $this->fail('No live form for section '.$sectionId.' on '.$path);
    }

    private function token(array $form): array
    {
        return ['_t' => $form['token']];
    }

    private function visitor(array $form, array $over = []): array
    {
        return array_merge(['name' => 'Asha Rao', 'email' => 'Asha@Client.test', 'phone' => '+91 98200 12345', 'message' => "Two lines\nof a brief"], $this->token($form), $over);
    }

    private function leads(Tenant $site): int
    {
        return $this->inTenant($site, fn () => SiteLead::query()->count());
    }

    private function inTenant(Tenant $site, callable $callback): mixed
    {
        tenancy()->initialize($site);
        try {
            return $callback();
        } finally {
            tenancy()->end();
        }
    }
}
