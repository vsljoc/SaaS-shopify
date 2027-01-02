<?php

declare(strict_types=1);

namespace App\Site\Leads;

use App\Site\Sections\Field;
use Closure;

/**
 * What one section's form asks for and where its messages go, read from the section's saved
 * settings (never from the visitor's request). Built by a CollectsLeads section type.
 *
 * $fields maps name, email, phone and message to 'required' or 'optional'; a field that is not
 * listed is not on the form. $extras turns the request input into the form's own extra values
 * (a stay enquiry's place, dates and guests), stored in the lead's `fields`. A custom form has
 * $questions instead of all of these. $deliver says where messages go: both, inbox or email.
 */
final class LeadForm
{
    public const FIELDS = ['name', 'email', 'phone', 'message'];

    /**
     * @param  array<string, 'required'|'optional'>  $fields
     * @param  (Closure(array<string, mixed>): array<string, string>)|null  $extras
     * @param  list<string>  $choices2  options of a second list (guests, a class, a budget)
     * @param  list<Question>  $questions  what a custom form asks
     * @param  list<string>  $choices  options of the "what are you looking for" list (none: no list)
     */
    public function __construct(
        public readonly string $kind,
        public readonly string $title,
        public readonly array $fields,
        public readonly ?string $notifyEmail,
        public readonly string $successText,
        public readonly ?Closure $extras = null,
        public readonly array $choices = [],
        public readonly string $choiceLabel = 'What are you looking for?',
        public readonly bool $askDate = false,
        public readonly string $dateLabel = 'Date',
        public readonly bool $askPhoto = false,
        public readonly string $photoLabel = 'Your photo',
        public readonly array $choices2 = [],
        public readonly string $choice2Label = 'Choose one',
        public readonly bool $takesAbout = false,
        public readonly bool $pastDates = false,
        public readonly string $deliver = 'both',
        public readonly array $questions = [],
    ) {}

    /** Where messages go, as the owner chooses it in the editor. */
    public const DELIVER = ['both' => 'Leads in your admin panel, and email', 'inbox' => 'Only Leads in your admin panel', 'email' => 'Only email'];

    public static function deliverField(): Field
    {
        return Field::select('deliver', 'Where messages go', self::DELIVER)
            ->help('With only email nothing is kept in your admin panel, unless the email cannot be sent: then it is saved under Leads so it is not lost.');
    }

    public static function deliverFrom(array $settings): string
    {
        $value = $settings['deliver'] ?? null;

        return is_string($value) && isset(self::DELIVER[$value]) ? $value : 'both';
    }

    /** The lead field that holds what the visitor was looking at. */
    public const ABOUT = 'Asked about';

    /** The words after ?about= (or a button's own) as plain text of at most 160 characters. */
    public static function about(mixed $value): string
    {
        return is_string($value) ? mb_substr(trim((string) preg_replace('/[\s\p{C}]+/u', ' ', strip_tags($value))), 0, 160) : '';
    }

    /**
     * The choice these words name ("class 3" finds "Class 3"), so the form opens with it picked.
     *
     * @param list<string> $choices
     */
    public static function pick(string $about, array $choices): ?string
    {
        foreach ($choices as $choice) {
            if ($about !== '' && mb_strtolower($choice) === mb_strtolower($about)) {
                return $choice;
            }
        }

        return null;
    }

    /** Largest picture a visitor may attach, in kilobytes (lower when the server takes less). */
    public const PHOTO_MAX_KB = 8192;

    /** What an attached picture must be, besides its size. */
    public const PHOTO_RULES = ['file', 'image', 'mimes:jpg,jpeg,png,webp', 'dimensions:min_width=200,min_height=200,max_width=9000,max_height=9000'];

    public static function photoMaxKb(): int
    {
        $bytes = static function (string $value): int {
            $value = trim($value);
            $n = (int) $value;
            return match (strtolower(substr($value, -1))) { 'g' => $n * 1073741824, 'm' => $n * 1048576, 'k' => $n * 1024, default => $n };
        };
        $limits = array_filter([$bytes((string) ini_get('upload_max_filesize')), $bytes((string) ini_get('post_max_size')) - 262144], static fn (int $b) => $b > 0);

        return max(256, min(self::PHOTO_MAX_KB, intdiv($limits === [] ? self::PHOTO_MAX_KB * 1024 : min($limits), 1024)));
    }

    /** "8 MB", "2 MB", "512 KB" for the form and its messages. */
    public static function photoMaxLabel(): string
    {
        $kb = self::photoMaxKb();

        return $kb >= 1024 ? rtrim(rtrim(number_format($kb / 1024, 1), '0'), '.').' MB' : $kb.' KB';
    }

    /** Owner-written choices: one per line, trimmed, unique, at most 12 of up to 60 characters. @return list<string> */
    public static function choicesFrom(mixed $text): array
    {
        $lines = preg_split('/\R/', is_string($text) ? $text : '') ?: [];
        $out = [];
        foreach ($lines as $line) {
            $line = mb_substr(trim(strip_tags($line)), 0, 60);
            if ($line !== '' && ! in_array($line, $out, true)) {
                $out[] = $line;
            }
        }

        return array_slice($out, 0, 12);
    }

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

        foreach ($this->questions as $question) {
            $rules += $question->rules();
        }
        if ($this->choices !== []) {
            $rules['service'] = ['nullable', 'string', \Illuminate\Validation\Rule::in($this->choices)];
        }
        if ($this->choices2 !== []) {
            $rules['option'] = ['nullable', 'string', \Illuminate\Validation\Rule::in($this->choices2)];
        }
        if ($this->takesAbout) {
            $rules['about'] = ['nullable', 'string', 'max:400'];
        }
        if ($this->askPhoto) {
            $rules['photo'] = ['nullable', ...self::PHOTO_RULES, 'max:'.self::photoMaxKb()];
        }
        if ($this->askDate) {
            $rules['date'] = ['nullable', 'date_format:Y-m-d', 'after_or_equal:1920-01-01', 'before:2100-01-01'];
        }

        return $rules;
    }

    /**
     * The checked answers of a custom form: the lead's own columns, the other answers under their
     * question's words in the form's order, and the picture with the field it came in.
     *
     * @return array{0: array<string, string>, 1: array<string, string>, 2: ?\Illuminate\Http\UploadedFile, 3: string}
     */
    public function answers(array $values): array
    {
        $own = $extras = [];
        $photo = null;
        $photoField = 'photo';
        foreach ($this->questions as $question) {
            $value = $values[$question->name()] ?? null;
            if ($question->type === 'photo') {
                $photo = $value instanceof \Illuminate\Http\UploadedFile ? $value : null;
                $photoField = $question->name();
                continue;
            }
            $answer = $question->answer($value);
            if ($answer === '') {
                continue;
            }
            if (in_array($question->type, ['name', 'email', 'phone'], true)) {
                $own[$question->type] = $answer;
                continue;
            }
            $label = $question->label;
            for ($n = 2; isset($extras[$label]); $n++) {
                $label = $question->label.' ('.$n.')';
            }
            $extras[$label] = $answer;
        }

        return [$own, $extras, $photo, $photoField];
    }

    /** @return array<string, string> */
    public function extras(array $input): array
    {
        $extras = $this->extras ? ($this->extras)($input) : [];
        $about = $this->takesAbout ? self::about($input['about'] ?? null) : '';
        if ($about !== '') {
            $extras[self::ABOUT] = $about;
        }
        $choice = is_string($input['service'] ?? null) ? trim($input['service']) : '';
        if ($this->choices !== [] && in_array($choice, $this->choices, true)) {
            $extras[$this->choiceLabel] = $choice;
        }
        $option = is_string($input['option'] ?? null) ? trim($input['option']) : '';
        if ($this->choices2 !== [] && in_array($option, $this->choices2, true)) {
            // Both lists may carry the same label; the second one then gets a number instead of replacing it.
            $extras[isset($extras[$this->choice2Label]) ? $this->choice2Label.' (2)' : $this->choice2Label] = $option;
        }
        $date = is_string($input['date'] ?? null) ? trim($input['date']) : '';
        if ($this->askDate && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) && ($d = \DateTimeImmutable::createFromFormat('!Y-m-d', $date)) !== false) {
            $extras[$this->dateLabel] = $d->format('j M Y');
        }

        return $extras;
    }
}
