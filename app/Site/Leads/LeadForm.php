<?php

declare(strict_types=1);

namespace App\Site\Leads;

use Closure;

/**
 * What one section's form asks for and where its messages go, read from the section's saved
 * settings (never from the visitor's request). Built by a CollectsLeads section type.
 *
 * $fields maps name, email, phone and message to 'required' or 'optional'; a field that is not
 * listed is not on the form. $extras turns the request input into the form's own extra values
 * (a stay enquiry's place, dates and guests), stored in the lead's `fields`.
 */
final class LeadForm
{
    public const FIELDS = ['name', 'email', 'phone', 'message'];

    /**
     * @param  array<string, 'required'|'optional'>  $fields
     * @param  (Closure(array<string, mixed>): array<string, string>)|null  $extras
     */
    public function __construct(
        public readonly string $kind,
        public readonly string $title,
        public readonly array $fields,
        public readonly ?string $notifyEmail,
        public readonly string $successText,
        public readonly ?Closure $extras = null,
    ) {}

    public function has(string $field): bool
    {
        return isset($this->fields[$field]);
    }

    public function requires(string $field): bool
    {
        return ($this->fields[$field] ?? null) === 'required';
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        $max = ['name' => 120, 'email' => 254, 'phone' => 40, 'message' => 2000];
        $rules = [];
        foreach ($this->fields as $field => $need) {
            $rules[$field] = [$need === 'required' ? 'required' : 'nullable', 'string', 'max:'.$max[$field]];
            if ($field === 'email') {
                $rules[$field][] = 'email:rfc';
            }
            if ($field === 'phone') {
                $rules[$field][] = 'regex:/^[0-9+()\-.\s]{6,40}$/';
            }
        }

        return $rules;
    }

    /** @return array<string, string> */
    public function extras(array $input): array
    {
        return $this->extras ? ($this->extras)($input) : [];
    }
}
