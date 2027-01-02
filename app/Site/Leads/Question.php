<?php

declare(strict_types=1);

namespace App\Site\Leads;

use App\Site\Sections\Field;
use Illuminate\Validation\Rule;

/**
 * One question of a custom form (Types\CustomForm), read from the section's saved blocks
 * (design/notes/LEADS.md). The visitor's answer arrives under name(). A name, email and phone go
 * to the lead's own columns, a photo to its attachment; every other answer is kept in the lead's
 * `fields` under the question's words.
 */
final class Question
{
    /** type => [name in the editor, most of them in one form, starting words]. */
    public const TYPES = [
        'name' => ['Name', 1, 'Your name'],
        'email' => ['Email', 1, 'Email'],
        'phone' => ['Phone number', 1, 'Phone'],
        'short' => ['Short answer', 15, 'Your question'],
        'long' => ['Long answer', 8, 'Tell us more'],
        'number' => ['Number', 8, 'How many?'],
        'date' => ['Date', 6, 'Date'],
        'choice' => ['Pick one', 12, 'Choose one'],
        'several' => ['Pick many', 8, 'Choose all that fit'],
        'agree' => ['Tick box', 4, 'I agree to be contacted'],
        'photo' => ['Photo', 1, 'Your photo'],
    ];

    private const WITH_OPTIONS = ['choice', 'several'];

    /** @param list<string> $options */
    private function __construct(
        public readonly int $index,
        public readonly string $id,
        public readonly string $type,
        public readonly string $label,
        public readonly string $help,
        public readonly bool $required,
        public readonly bool $wide,
        public readonly array $options,
        public readonly bool $asList,
    ) {}

    /** The blocks a custom form is made of. @return array<string, array{name: string, max: int, fields: list<Field>}> */
    public static function blocks(): array
    {
        $blocks = [];
        foreach (self::TYPES as $type => [$name, $max, $label]) {
            $fields = [Field::text('label', $type === 'agree' ? 'What they agree to' : 'Question', 160)->required()->default($label)];
            if (in_array($type, self::WITH_OPTIONS, true)) {
                $fields[] = Field::textarea('options', 'Answers to pick from (one per line)', 1200)->required()->default("First answer\nSecond answer");
            }
            if ($type === 'choice') {
                $fields[] = Field::select('show', 'Show the answers as', ['list' => 'A drop-down list', 'buttons' => 'Buttons, all visible']);
            }
            $fields[] = Field::toggle('required', 'Must be answered', in_array($type, ['name', 'email'], true));
            $fields[] = Field::text('help', 'Small text under it (optional)', 200);
            if (! in_array($type, ['long', 'several', 'agree', 'photo'], true)) {
                $fields[] = Field::select('width', 'Width on a computer', ['half' => 'Half a row', 'full' => 'A whole row']);
            }
            $blocks[$type] = ['name' => $name, 'max' => $max, 'fields' => $fields];
        }

        return $blocks;
    }

    /** @return list<self> questions that can be asked (one to pick from needs answers) */
    public static function fromBlocks(array $blocks): array
    {
        $out = [];
        foreach (array_values($blocks) as $i => $block) {
            $type = is_array($block) ? (string) ($block['type'] ?? '') : '';
            $id = is_array($block) ? (string) ($block['id'] ?? '') : '';
            $settings = is_array($block['settings'] ?? null) ? $block['settings'] : [];
            $label = self::line($settings['label'] ?? '', 160);
            $options = in_array($type, self::WITH_OPTIONS, true) ? self::optionsFrom($settings['options'] ?? '') : [];
            if (! isset(self::TYPES[$type]) || ! preg_match('/^[a-z0-9_-]{1,32}$/', $id) || $label === ''
                || ($options === [] && in_array($type, self::WITH_OPTIONS, true))) {
                continue;
            }
            $out[] = new self(
                index: $i, id: $id, type: $type, label: $label, help: self::line($settings['help'] ?? '', 200),
                required: (bool) ($settings['required'] ?? false),
                wide: ($settings['width'] ?? (in_array($type, ['long', 'several', 'agree', 'photo'], true) ? 'full' : 'half')) === 'full',
                options: $options, asList: ($settings['show'] ?? 'list') !== 'buttons',
            );
        }

        return $out;
    }

    public function name(): string
    {
        return 'f_'.$this->id;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $need = $this->required ? 'required' : 'nullable';
        $name = $this->name();

        return match ($this->type) {
            'name' => [$name => [$need, 'string', 'max:120']],
            'email' => [$name => [$need, 'string', 'max:254', 'email:rfc']],
            'phone' => [$name => [$need, 'string', 'max:40', 'regex:/^[0-9+()\-.\s]{6,40}$/']],
            'short' => [$name => [$need, 'string', 'max:300']],
            'long' => [$name => [$need, 'string', 'max:3000']],
            'number' => [$name => [$need, 'numeric', 'between:-999999999999,999999999999']],
            'date' => [$name => [$need, 'date_format:Y-m-d', 'after_or_equal:1900-01-01', 'before:2100-01-01']],
            'choice' => [$name => [$need, 'string', Rule::in($this->options)]],
            'several' => [$name => [$need, 'array', 'max:'.count($this->options)], $name.'.*' => ['string', Rule::in($this->options)]],
            'agree' => [$name => $this->required ? ['accepted'] : ['nullable', 'in:1']],
            'photo' => [$name => [$need, ...LeadForm::PHOTO_RULES, 'max:'.LeadForm::photoMaxKb()]],
        };
    }

    /** The words shown when this answer is not right. @return array<string, string> */
    public function messages(): array
    {
        $n = $this->name();
        $type = LeadForm::photoMaxLabel();

        return [
            "$n.required" => match ($this->type) { 'choice' => 'Pick one.', 'several' => 'Pick at least one.', 'photo' => 'Add a photo.', default => 'Please fill this in.' },
            "$n.accepted" => 'Tick this box to send the form.',
            "$n.email" => 'Enter a valid email address.',
            "$n.regex" => 'Enter a phone number with digits only (spaces, + and - are fine).',
            "$n.numeric" => 'Enter a number.',
            "$n.between" => 'This number is too large.',
            "$n.date_format" => 'Enter a date.', "$n.after_or_equal" => 'Enter a date after 1900.', "$n.before" => 'Enter a date before 2100.',
            "$n.in" => 'Pick one of the answers.', "$n.*.in" => 'Pick from the answers shown.', "$n.array" => 'Pick from the answers shown.',
            "$n.uploaded" => "The photo did not arrive. Send a JPG, PNG or WebP up to $type.",
            "$n.image" => 'Send the photo as a JPG, PNG or WebP picture.', "$n.mimes" => 'Send the photo as a JPG, PNG or WebP picture.',
            "$n.dimensions" => 'Send a photo between 200 and 9000 pixels wide and high.',
            "$n.max" => $this->type === 'photo' ? "The photo is too large. Send one up to $type." : 'This answer is too long.',
        ];
    }

    /** A checked answer as the plain words the owner reads; '' when it was left empty. */
    public function answer(mixed $value): string
    {
        return match ($this->type) {
            'several' => implode(', ', array_values(array_intersect($this->options, is_array($value) ? $value : []))),
            'agree' => in_array($value, [1, '1', 'on', 'yes', 'true', true], true) ? 'Yes' : '',
            'date' => is_string($value) && ($d = \DateTimeImmutable::createFromFormat('!Y-m-d', $value)) ? $d->format('j M Y') : '',
            'photo' => '',
            'choice' => is_string($value) ? $value : '',
            default => is_scalar($value) ? trim(strip_tags(str_replace("\r\n", "\n", (string) $value))) : '',
        };
    }

    /** One per line, unique, at most 30 of up to 100 characters. @return list<string> */
    private static function optionsFrom(mixed $text): array
    {
        $lines = array_map(static fn (string $l): string => self::line($l, 100), preg_split('/\R/', is_string($text) ? $text : '') ?: []);

        return array_slice(array_values(array_unique(array_filter($lines, static fn (string $l): bool => $l !== ''))), 0, 30);
    }

    private static function line(mixed $value, int $max): string
    {
        return is_string($value) ? mb_substr(trim((string) preg_replace('/\s+/u', ' ', strip_tags($value))), 0, $max) : '';
    }
}
