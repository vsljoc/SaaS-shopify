<?php

declare(strict_types=1);

namespace App\Services\Calendar;

use App\Models\Calendar\EventType;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The owner's own questions on a meeting type. Answers are saved with the question's text, so a booking still
 * reads correctly after the question is changed or removed.
 */
final class Questions
{
    public const MAX = 8;

    public const TYPES = ['text' => 'Short text', 'long' => 'Long text', 'choice' => 'Choose from a list', 'yes_no' => 'Yes or no'];

    /** The form's rows as saved. Rows without a question are left out. */
    public static function fromForm(array $rows): array
    {
        $list = [];
        foreach (array_slice(array_values($rows), 0, self::MAX) as $i => $row) {
            $label = trim((string) ($row['label'] ?? ''));
            if ($label === '') {
                continue;
            }
            $type = array_key_exists((string) ($row['type'] ?? ''), self::TYPES) ? (string) $row['type'] : 'text';
            $options = array_values(array_unique(array_filter(array_map(fn ($o) => mb_substr(trim($o), 0, 80), explode(',', (string) ($row['options'] ?? ''))), 'strlen')));
            if ($type === 'choice' && count($options) < 2) {
                throw ValidationException::withMessages(['questions.'.$i.'.options' => 'Give "'.$label.'" at least two choices, separated by commas.']);
            }
            if (in_array(mb_strtolower($label), array_map(fn ($q) => mb_strtolower($q['label']), $list), true)) {
                throw ValidationException::withMessages(['questions.'.$i.'.label' => '"'.$label.'" is there twice. Give each question its own text.']);
            }
            $list[] = ['id' => 'q'.(count($list) + 1), 'label' => $label, 'type' => $type, 'options' => $type === 'choice' ? array_slice($options, 0, 20) : [], 'required' => ! empty($row['required'])];
        }

        return $list;
    }

    /** @return list<array{id:string, label:string, type:string, options:list<string>, required:bool}> */
    public static function of(?EventType $type): array
    {
        return array_values(array_filter((array) ($type?->questions ?? []), fn ($q) => is_array($q) && isset($q['id'], $q['label'], $q['type'])));
    }

    /** Validation rules for answers[q1], answers[q2]… The owner booking for someone may leave them empty. */
    public static function rules(?EventType $type, bool $enforce = true): array
    {
        $rules = ['answers' => ['nullable', 'array']];
        foreach (self::of($type) as $q) {
            $need = $enforce && $q['required'] ? 'required' : 'nullable';
            $rules['answers.'.$q['id']] = match ($q['type']) {
                'choice' => [$need, 'string', Rule::in($q['options'])],
                'yes_no' => [$need, 'string', 'in:Yes,No'],
                'long' => [$need, 'string', 'max:2000'],
                default => [$need, 'string', 'max:300'],
            };
        }

        return $rules;
    }

    /** Each question by its own name in messages, instead of "answers.q1". */
    public static function names(?EventType $type): array
    {
        return collect(self::of($type))->mapWithKeys(fn ($q) => ['answers.'.$q['id'] => '"'.$q['label'].'"'])->all();
    }

    /** A saved question as shown before its answer: "Company:", "First visit?". */
    public static function heading(string $question): string
    {
        return $question === 'notes' ? 'Notes:' : (preg_match('/[?:!.]$/u', $question) ? $question : $question.':');
    }

    /** What is saved with the booking: the question's text and the answer, plus the free note. */
    public static function answers(?EventType $type, array $given, ?string $notes): array
    {
        $out = [];
        foreach (self::of($type) as $q) {
            $value = trim((string) ($given[$q['id']] ?? ''));
            if ($value !== '') {
                $out[$q['label']] = $value;
            }
        }
        $notes = trim((string) $notes);

        return $notes === '' ? $out : $out + ['notes' => $notes];
    }
}
