<?php

declare(strict_types=1);

namespace App\Services;

use App\Mail\NewLead;
use App\Models\Tenant;
use App\Models\Tenant\SiteLead;
use App\Models\Tenant\SitePage;
use App\Models\User;
use App\Site\Leads\CollectsLeads;
use App\Site\Leads\FormToken;
use App\Site\Leads\LeadForm;
use App\Site\Sections\Registry;
use App\Site\Sections\SectionView;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

use function Illuminate\Support\defer;

/**
 * Takes a message a visitor sends through a site form (design/notes/LEADS.md). Call inside the
 * site's tenant context (the public site's request).
 *
 * The form is found on the server: a published, visible section of a CollectsLeads type on a
 * published page. What it asks for and who is told come from that section's saved settings, never
 * from the request. Bots (the hidden "website" field filled, a missing or too quick form token)
 * and repeats get the normal thank-you but nothing is stored.
 */
final class LeadService
{
    /** Messages one site accepts per hour, whatever their source. */
    public const SITE_PER_HOUR = 60;
    public const HONEYPOT = 'website';

    public function __construct(private readonly Registry $registry) {}

    /**
     * The section's form and its page, or a 404 when the address names no live form.
     *
     * @return array{page: SitePage, section: array, settings: array, form: LeadForm}
     */
    public function locate(int $pageId, string $sectionId): array
    {
        $page = SitePage::query()->whereKey($pageId)->whereNotNull('published')
            ->where(fn ($q) => $q->where('visible', true)->orWhere('kind', SitePage::KIND_HOME))
            ->first();
        foreach ($page?->published ?? [] as $section) {
            if (! is_array($section) || ($section['id'] ?? null) !== $sectionId || ! empty($section['hidden'])) {
                continue;
            }
            $type = $this->registry->get((string) ($section['type'] ?? ''));
            if (! $type instanceof CollectsLeads) {
                break;
            }
            $settings = is_array($section['settings'] ?? null) ? $section['settings'] : [];
            foreach ($type->fields() as $field) {
                $settings[$field->key] ??= $field->defaultValue();
            }
            $form = $type->leadForm($settings);
            if ($form) {
                return ['page' => $page, 'section' => $section, 'settings' => $settings, 'form' => $form];
            }
            break;
        }

        throw new NotFoundHttpException('No form here.');
    }

    /**
     * Validates and stores the message. Returns the lead, or null when it was dropped as spam or
     * a repeat. Throws a ValidationException for a visitor's mistake.
     *
     * @param  array<string, mixed>  $input
     */
    public function capture(Tenant $site, int $pageId, string $sectionId, array $input, string $ip, string $sourceUrl): ?SiteLead
    {
        ['page' => $page, 'section' => $section, 'settings' => $settings, 'form' => $form] = $this->locate($pageId, $sectionId);

        if (filled($input[self::HONEYPOT] ?? null)) {
            return null;
        }
        $age = FormToken::age($input[FormToken::FIELD] ?? null);
        if ($age === null || $age < FormToken::MIN_SECONDS) {
            return null;
        }

        $values = Validator::make($input, $form->rules(), [
            'phone.regex' => 'Enter a phone number with digits only (spaces, + and - are fine).',
            'photo.uploaded' => 'The photo did not arrive. Send a JPG, PNG or WebP up to '.LeadForm::photoMaxLabel().'.',
            'photo.max' => 'The photo is too large. Send one up to '.LeadForm::photoMaxLabel().'.',
            'photo.image' => 'Send the photo as a JPG, PNG or WebP picture.',
            'photo.mimes' => 'Send the photo as a JPG, PNG or WebP picture.',
            'photo.dimensions' => 'Send a photo between 200 and 9000 pixels wide and high.',
        ], ['email' => 'email address'])->validate();
        $photo = $form->askPhoto && ($values['photo'] ?? null) instanceof \Illuminate\Http\UploadedFile ? $values['photo'] : null;
        unset($values['photo']);
        $values = array_map(fn ($v) => is_string($v) ? trim(strip_tags($v)) : '', $values);
        if (! $form->has('email') || $values['email'] === '') {
            // A message nobody can answer is no use: forms without email need a phone at least.
            if (($values['phone'] ?? '') === '') {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    $form->has('phone') ? 'phone' : 'email' => 'Enter an email address or a phone number so we can reply.',
                ]);
            }
        }

        $ipHash = hash_hmac('sha256', $ip, (string) config('app.key'));
        if (RateLimiter::tooManyAttempts('leads:'.$site->getKey(), self::SITE_PER_HOUR)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'form' => 'We are getting a lot of messages right now. Please try again in a little while.',
            ]);
        }

        $email = mb_strtolower($values['email'] ?? '');
        $message = $values['message'] ?? '';
        $extras = $form->extras($input);
        // The same visitor sending the same message again (a double click, a refresh) is one lead. The
        // same words about another property, class or date are a new one.
        $repeat = SiteLead::query()->where('section_id', $sectionId)->where('ip_hash', $ipHash)
            ->where('email', $email)->where('message', $message === '' ? null : $message)
            ->where('created_at', '>=', now()->subMinutes(10))->get(['id', 'fields'])
            ->contains(fn (SiteLead $lead) => (array) $lead->fields == $extras);
        if ($repeat) {
            return null;
        }
        RateLimiter::hit('leads:'.$site->getKey(), 3600);

        // The picture is decoded and saved again (no hidden data, never the visitor's own file) on the
        // site's private disk; only the owner's inbox serves it.
        $attachment = null;
        if ($photo !== null) {
            $attachment = app(\App\Support\ImageProcessor::class)->store($photo, 'leads', 2400, 2400, false, 'local');
            if ($attachment === null) {
                throw \Illuminate\Validation\ValidationException::withMessages(['photo' => 'This picture could not be read. Send a JPG, PNG or WebP photo.']);
            }
        }

        $lead = SiteLead::query()->create([
            'kind' => $form->kind,
            'page_id' => $page->id,
            'section_id' => $sectionId,
            'form_title' => mb_substr($form->title, 0, 120),
            'name' => $values['name'] ?? '',
            'email' => $email,
            'phone' => $values['phone'] ?? '',
            'message' => $message === '' ? null : $message,
            'fields' => $extras ?: new \stdClass(),
            'source_url' => mb_substr($sourceUrl, 0, 500),
            'ip_hash' => $ipHash,
            'attachment' => $attachment,
        ]);

        $this->notify($site, $form, $lead);
        \App\Services\Push\Alerts::site($site, 'leads', 'New message at '.$site->store_name, trim(($lead->name ?: $lead->email).': '.($lead->message ?: $lead->form_title), ': '),
            \App\Services\Push\Alerts::path('sites.leads.show', ['tenantId' => $site->getKey(), 'leadId' => $lead->id]), 'lead-'.$site->getKey().'-'.$lead->id);

        return $lead;
    }

    /** Emails the owner after the response, so a slow mail server never holds up the visitor. */
    private function notify(Tenant $site, LeadForm $form, SiteLead $lead): void
    {
        $to = $form->notifyEmail ?? $this->ownerEmail($site);
        if ($to === null) {
            return;
        }
        $mail = new NewLead(
            siteName: (string) ($site->store_name ?: 'your site'),
            kind: $lead->kind,
            formTitle: $lead->form_title,
            name: $lead->name,
            email: $lead->email,
            phone: $lead->phone,
            message: (string) $lead->message,
            fields: $lead->fields,
            sourceUrl: $lead->source_url,
            // The inbox lives on the central host, not on the site's own address.
            inboxUrl: app(ToolSwitches::class)->on('leads') ? rtrim((string) config('app.url'), '/').route('sites.leads.show', ['tenantId' => $site->getKey(), 'leadId' => $lead->id], false) : null,
            hasPhoto: $lead->attachment !== null,
        );
        defer(fn () => rescue(fn () => app(SiteMailService::class)->send($site, $to, $mail)));
    }

    private function ownerEmail(Tenant $site): ?string
    {
        $owner = $site->owner_id ? User::on(config('tenancy.database.central_connection'))->find($site->owner_id) : null;

        return SectionView::email(is_string($owner?->email) ? $owner->email : null);
    }
}
