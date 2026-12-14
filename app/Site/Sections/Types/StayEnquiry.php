<?php

declare(strict_types=1);

namespace App\Site\Sections\Types;

use App\Site\Sections\Field;
use App\Site\Sections\RenderContext;
use App\Site\Sections\SectionType;
use App\Site\Sections\SectionView as V;
use App\Site\Stays\StaySearch as Search;
use Illuminate\Support\Facades\Route;

/**
 * The page a "Stay search" opens: it reads the search from the query string (App\Site\Stays\StaySearch)
 * and shows it as a summary with ways to ask about it.
 *
 * Wiring a booking backend: register a POST route named `tenant.stays.enquiry` (in routes/tenant.php).
 * From then on this section renders a form to it (CSRF token, the search as hidden StaySearch fields,
 * plus name, email, phone and message), so the template needs no change. Until then it offers an email
 * and a WhatsApp message, both filled in with the search.
 */
final class StayEnquiry extends SectionType
{
    public const ROUTE = 'tenant.stays.enquiry';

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
            Field::text('send_label', 'Send button label (when bookings are connected)', 40),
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
            'send_label' => 'Send enquiry',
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
        $digits = preg_replace('/\D/', '', (string) ($settings['whatsapp'] ?? ''));
        if ($digits !== '' && (strlen($digits) < 8 || strlen($digits) > 15)) {
            $errors['whatsapp'] = 'Enter the WhatsApp number with its country code (8 to 15 digits).';
        }

        return $errors;
    }

    public function data(array $settings, array $blocks, RenderContext $context): ?array
    {
        $search = Search::fromQuery($context->query);
        $summary = $search->summary();
        $email = V::email($settings['email'] ?? null);
        $digits = preg_replace('/\D/', '', (string) ($settings['whatsapp'] ?? ''));
        $message = "Hello! I would like to ask about a stay:\n".$summary;
        $live = ! $context->demo && ! $context->editing && ! $context->preview;

        return [
            'search' => $search,
            'mailto' => $email ? 'mailto:'.$email.'?subject='.rawurlencode('Stay enquiry'.($search->destination !== '' ? ': '.$search->destination : '')).'&body='.rawurlencode($message) : null,
            'whatsapp' => strlen($digits) >= 8 && strlen($digits) <= 15 ? 'https://wa.me/'.$digits.'?text='.rawurlencode($message) : null,
            // The booking backend's endpoint, once one is registered (see the class comment).
            'endpoint' => $live && Route::has(self::ROUTE) ? route(self::ROUTE) : null,
        ];
    }
}
