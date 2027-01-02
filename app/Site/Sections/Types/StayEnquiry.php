<?php

declare(strict_types=1);

namespace App\Site\Sections\Types;

use App\Site\Leads\CollectsLeads;
use App\Site\Leads\LeadForm;
use App\Site\Sections\Field;
use App\Site\Sections\RenderContext;
use App\Site\Sections\SectionType;
use App\Site\Sections\SectionView as V;
use App\Site\Stays\StaySearch as Search;

/**
 * The page a "Stay search" opens: it reads the search from the query string (App\Site\Stays\StaySearch)
 * and shows it as a summary with ways to ask about it.
 *
 * With "form" on, a searched stay gets an enquiry form (name, email, phone, message, plus the search
 * as hidden StaySearch fields). It is a site form like Contact's: the enquiry is kept under Leads with
 * the place, dates and guests, and emailed to the owner (design/notes/LEADS.md). The email and
 * WhatsApp buttons, filled in with the search, stay as the other ways to ask.
 */
final class StayEnquiry extends SectionType implements CollectsLeads
{
    public function key(): string { return 'stay-enquiry'; }

    public function name(): string { return 'Stay enquiry'; }

    public function group(): string { return 'contact'; }

    public function description(): string { return 'Shows the stay a visitor searched for, with ways to ask about it.'; }

    public function fields(): array
    {
        return [
            Field::text('heading', 'Heading', 120),
            Field::textarea('text', 'Text (optional)', 300),
            Field::text('empty_text', 'Line when nothing was searched', 160),
            Field::text('email', 'Email for enquiries', 254),
            Field::text('whatsapp', 'WhatsApp number (optional)', 20)->help('With the country code, e.g. +91 98765 43210.'),
            Field::text('email_label', 'Email button label', 40),
            Field::text('whatsapp_label', 'WhatsApp button label', 40),
            Field::toggle('form', 'Show an enquiry form', false),
            Field::text('send_label', 'Send button label', 40),
            Field::text('success_text', 'Thank-you line after sending', 200),
            LeadForm::deliverField(),
            Field::text('notify_email', 'Send new enquiries to (optional)', 254)->help('Leave it empty to use the email above, or your account email.'),
            Field::text('change_label', 'Change search link label', 40),
            Field::link('change_link', 'Change search opens'),
            Field::color('background', 'Background'),
            Field::text('anchor', 'Section link name (optional)', 40),
        ];
    }

    public function defaults(): array
    {
        return [
            'heading' => 'Your stay',
            'empty_text' => 'Search for a place and dates to start an enquiry.',
            'email_label' => 'Email us about this stay',
            'whatsapp_label' => 'Ask on WhatsApp',
            'form' => true,
            'send_label' => 'Send enquiry',
            'success_text' => 'Thank you! We got your enquiry and will reply soon.',
            'change_label' => 'Change search',
            'anchor' => 'enquiry',
        ];
    }

    public function validate(array $settings): array
    {
        $errors = [];
        if (filled($settings['email'] ?? '') && ! V::email($settings['email'])) {
            $errors['email'] = 'Enter a valid email address.';
        }
        if (filled($settings['notify_email'] ?? '') && ! V::email($settings['notify_email'])) {
            $errors['notify_email'] = 'Enter a valid email address.';
        }
        $digits = preg_replace('/\D/', '', (string) ($settings['whatsapp'] ?? ''));
        if ($digits !== '' && (strlen($digits) < 8 || strlen($digits) > 15)) {
            $errors['whatsapp'] = 'Enter the WhatsApp number with its country code (8 to 15 digits).';
        }

        return $errors;
    }

    public function leadForm(array $settings, array $blocks = []): ?LeadForm
    {
        if (empty($settings['form'])) {
            return null;
        }

        return new LeadForm(
            kind: 'enquiry',
            title: trim((string) ($settings['heading'] ?? '')) ?: 'Stay enquiry',
            fields: ['name' => 'required', 'email' => 'required', 'phone' => 'optional', 'message' => 'optional'],
            notifyEmail: V::email((string) ($settings['notify_email'] ?? '')) ?? V::email((string) ($settings['email'] ?? '')),
            deliver: LeadForm::deliverFrom($settings),
            successText: trim((string) ($settings['success_text'] ?? '')) ?: 'Thank you! We got your enquiry and will reply soon.',
            extras: static function (array $input): array {
                $search = Search::fromQuery($input);
                $extras = [];
                if ($search->destination !== '') {
                    $extras['Where'] = $search->destination;
                }
                if ($search->datesLabel()) {
                    $extras['When'] = (string) $search->datesLabel();
                }
                $extras['Who'] = $search->guestsLabel();

                return $extras;
            },
        );
    }

    public function data(array $settings, array $blocks, RenderContext $context): ?array
    {
        $search = Search::fromQuery($context->query);
        $summary = $search->summary();
        $email = V::email($settings['email'] ?? null);
        $digits = preg_replace('/\D/', '', (string) ($settings['whatsapp'] ?? ''));
        $message = "Hello! I would like to ask about a stay:\n".$summary;

        return [
            'search' => $search,
            'mailto' => $email ? 'mailto:'.$email.'?subject='.rawurlencode('Stay enquiry'.($search->destination !== '' ? ': '.$search->destination : '')).'&body='.rawurlencode($message) : null,
            'whatsapp' => strlen($digits) >= 8 && strlen($digits) <= 15 ? 'https://wa.me/'.$digits.'?text='.rawurlencode($message) : null,
            'form' => $this->leadForm($settings),
        ];
    }
}
