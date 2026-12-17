<?php

declare(strict_types=1);

namespace App\Site\Sections\Types;

use App\Site\Leads\CollectsLeads;
use App\Site\Leads\LeadForm;
use App\Site\Sections\Field;
use App\Site\Sections\RenderContext;
use App\Site\Sections\SectionType;
use App\Site\Sections\SectionView;

final class Contact extends SectionType implements CollectsLeads
{
    public function key(): string { return 'contact'; }

    public function name(): string { return 'Contact'; }

    public function group(): string { return 'contact'; }

    public function description(): string { return 'A form visitors can send you, with your email, phone, address and a map link.'; }

    public function fields(): array
    {
        return [
            Field::text('heading', 'Heading', 120),
            Field::textarea('text', 'Text', 360),
            Field::text('email', 'Email', 254)->help('Shown large and opens the visitor’s email app. Leave it empty to use the email in your footer.'),
            Field::text('phone', 'Phone (optional)', 40),
            Field::textarea('address', 'Address (optional)', 300),
            Field::link('map_link', 'Map link (optional)'),
            Field::text('button_label', 'Button label (without the form)', 40),
            // The form (design/notes/LEADS.md). Off by default so sites made before it keep their
            // look; new Contact sections and the templates switch it on.
            Field::toggle('form', 'Show a form visitors can send', false),
            Field::toggle('form_phone', 'Ask for a phone number', true),
            Field::toggle('form_message', 'Ask for a message', true),
            Field::text('submit_label', 'Send button label', 40),
            Field::text('success_text', 'Thank-you line after sending', 200),
            Field::text('notify_email', 'Send new messages to (optional)', 254)->help('Leave it empty to get them at your account email. Every message is also kept under Leads.'),
            Field::color('background', 'Background'),
            Field::text('anchor', 'Section link name (optional)', 40),
        ];
    }

    public function defaults(): array
    {
        return [
            'heading' => 'Questions? Write to us', 'button_label' => 'Write to us', 'anchor' => 'contact',
            'form' => true, 'submit_label' => 'Send message', 'success_text' => 'Thank you! We got your message and will reply soon.',
        ];
    }

    public function validate(array $settings): array
    {
        if (filled($settings['notify_email'] ?? '') && ! SectionView::email((string) $settings['notify_email'])) {
            return ['notify_email' => 'Enter a valid email address.'];
        }

        return [];
    }

    public function leadForm(array $settings): ?LeadForm
    {
        if (empty($settings['form'])) {
            return null;
        }
        $fields = ['name' => 'required', 'email' => 'required'];
        if (! empty($settings['form_phone'])) {
            $fields['phone'] = 'optional';
        }
        if (! empty($settings['form_message'])) {
            $fields['message'] = 'required';
        }

        return new LeadForm(
            kind: 'contact',
            title: trim((string) ($settings['heading'] ?? '')) ?: 'Contact',
            fields: $fields,
            notifyEmail: SectionView::email((string) ($settings['notify_email'] ?? '')),
            successText: trim((string) ($settings['success_text'] ?? '')) ?: 'Thank you! We got your message and will reply soon.',
        );
    }

    /**
     * Hidden while there is no way to reach the owner (no form, email, phone or address). An empty
     * email falls back to the footer's.
     */
    public function data(array $settings, array $blocks, RenderContext $context): ?array
    {
        $email = SectionView::email($settings['email'] ?? '')
            ?? SectionView::email($context->theme['sections']['footer']['settings']['email'] ?? '');
        $tel = SectionView::tel($settings['phone'] ?? '');
        $address = trim((string) ($settings['address'] ?? ''));

        $form = $this->leadForm($settings);
        if ($form === null && $email === null && $tel === null && $address === '') {
            return null;
        }

        return ['email' => $email, 'tel' => $tel, 'form' => $form];
    }
}
