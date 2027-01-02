<?php

declare(strict_types=1);

namespace App\Site\Leads;

/**
 * A section type whose form sends messages to the site owner (Contact, Sign-up, Stay enquiry, Custom form).
 * App\Services\LeadService only accepts a message for a published section of such a type.
 */
interface CollectsLeads
{
    /**
     * The section's form, or null when its form is switched off. $settings already carry every
     * field's default; $blocks are the section's items (the questions of a custom form).
     */
    public function leadForm(array $settings, array $blocks = []): ?LeadForm;
}
