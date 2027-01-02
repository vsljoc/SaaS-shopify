<?php

declare(strict_types=1);

namespace App\Site\Sections\Types;

use App\Site\Leads\CollectsLeads;
use App\Site\Leads\LeadForm;
use App\Site\Sections\Field;
use App\Site\Sections\RenderContext;
use App\Site\Sections\SectionType;
use App\Site\Sections\SectionView;

/**
 * A sign-up band: a heading, a line of text and an email box (a waitlist, a newsletter, early
 * access). Each sign-up is kept under Leads and emailed to the owner (design/notes/LEADS.md).
 */
final class Signup extends SectionType implements CollectsLeads
{
    public function key(): string { return 'signup'; }

    public function name(): string { return 'Sign-up'; }

    public function group(): string { return 'contact'; }

    public function description(): string { return 'An email box for a waitlist, a newsletter or early access.'; }

    public function fields(): array
    {
        return [
            Field::text('eyebrow', 'Small line above the heading', 80),
            Field::text('heading', 'Heading', 120)->required(),
            Field::textarea('text', 'Text', 400),
            Field::toggle('ask_name', 'Ask for a name too', false),
            Field::text('submit_label', 'Button label', 40),
            Field::text('note', 'Small line under the form (optional)', 160),
            Field::text('success_text', 'Thank-you line after signing up', 200),
            LeadForm::deliverField(),
            Field::text('notify_email', 'Send new sign-ups to (optional)', 254)->help('Leave it empty to get them at your account email.'),
            Field::select('align', 'Layout', ['center' => 'Centred', 'split' => 'Text left, form right'], 'center'),
            Field::color('background', 'Background'),
            Field::text('anchor', 'Section link name (optional)', 40),
        ];
    }

    public function defaults(): array
    {
        return [
            'heading' => 'Be the first to know',
            'text' => 'Leave your email and we will write when something new is ready.',
            'submit_label' => 'Sign up',
            'note' => 'Only news from us. Leave the list any time.',
            'success_text' => 'You are on the list. Thank you!',
            'background' => 'surface',
            'anchor' => 'signup',
        ];
    }

    public function validate(array $settings): array
    {
        if (filled($settings['notify_email'] ?? '') && ! SectionView::email((string) $settings['notify_email'])) {
            return ['notify_email' => 'Enter a valid email address.'];
        }

        return [];
    }

    public function leadForm(array $settings, array $blocks = []): ?LeadForm
    {
        $fields = ['email' => 'required'];
        if (! empty($settings['ask_name'])) {
            $fields = ['name' => 'optional'] + $fields;
        }

        return new LeadForm(
            kind: 'signup',
            title: trim((string) ($settings['heading'] ?? '')) ?: 'Sign-up',
            fields: $fields,
            notifyEmail: SectionView::email((string) ($settings['notify_email'] ?? '')),
            deliver: LeadForm::deliverFrom($settings),
            successText: trim((string) ($settings['success_text'] ?? '')) ?: 'You are on the list. Thank you!',
        );
    }

    public function data(array $settings, array $blocks, RenderContext $context): ?array
    {
        return trim((string) ($settings['heading'] ?? '')) === '' ? null : ['form' => $this->leadForm($settings)];
    }
}
