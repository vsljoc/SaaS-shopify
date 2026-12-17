<?php

declare(strict_types=1);

namespace App\Site\Stays;

use DateTimeImmutable;
use DateTimeZone;

/**
 * A stay search as the "Stay search" section sends it and the "Stay enquiry" section (or, later, a
 * booking backend) reads it. The query string is the contract, so a backend can be wired without
 * touching the templates:
 *
 *   destination  free text, up to 120 characters
 *   check_in     Y-m-d, today or later
 *   check_out    Y-m-d, after check_in, at most 60 nights later
 *   guests       1 to 20 (default 2)
 *   rooms        1 to 10, never more than guests (default 1)
 *
 * fromQuery() never throws: a bad value is dropped (dates) or clamped (numbers), so a hand-edited
 * link still shows a sensible summary. A backend that must refuse bad input validates with rules()
 * first, e.g. `$request->validate(StaySearch::rules())`, then builds the search with fromQuery().
 */
final class StaySearch
{
    public const FIELDS = ['destination', 'check_in', 'check_out', 'guests', 'rooms'];

    public const MAX_NIGHTS = 60;

    private function __construct(
        public readonly string $destination,
        public readonly ?DateTimeImmutable $checkIn,
        public readonly ?DateTimeImmutable $checkOut,
        public readonly int $guests,
        public readonly int $rooms,
    ) {}

    /** @param array<string, mixed> $query */
    public static function fromQuery(array $query, ?DateTimeImmutable $today = null): self
    {
        $today = ($today ?? new DateTimeImmutable('today', new DateTimeZone('Asia/Kolkata')))->setTime(0, 0);
        $destination = trim(preg_replace('/\s+/u', ' ', strip_tags((string) ($query['destination'] ?? ''))) ?? '');
        $destination = mb_substr($destination, 0, 120);

        $in = self::date($query['check_in'] ?? null);
        $out = self::date($query['check_out'] ?? null);
        if ($in && $in < $today) {
            $in = null;
        }
        if ($out && (! $in || $out <= $in || $in->diff($out)->days > self::MAX_NIGHTS)) {
            $out = null;
        }

        $guests = self::int($query['guests'] ?? null, 1, 20, 2);
        $rooms = min(self::int($query['rooms'] ?? null, 1, 10, 1), $guests);

        return new self($destination, $in, $out, $guests, $rooms);
    }

    /** Laravel validation rules for the same fields, for a backend that wants to refuse bad input. */
    public static function rules(): array
    {
        return [
            'destination' => ['nullable', 'string', 'max:120'],
            'check_in' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'check_out' => ['nullable', 'date_format:Y-m-d', 'after:check_in'],
            'guests' => ['nullable', 'integer', 'between:1,20'],
            'rooms' => ['nullable', 'integer', 'between:1,10', 'lte:guests'],
        ];
    }

    /** True when the visitor searched for something (a place or dates); a bare page visit is not a search. */
    public function isSearch(): bool
    {
        return $this->destination !== '' || $this->checkIn !== null;
    }

    public function nights(): ?int
    {
        return $this->checkIn && $this->checkOut ? (int) $this->checkIn->diff($this->checkOut)->days : null;
    }

    /** The same search as query values (dates as Y-m-d), e.g. to pass it on to a backend. */
    public function toQuery(): array
    {
        return array_filter([
            'destination' => $this->destination,
            'check_in' => $this->checkIn?->format('Y-m-d'),
            'check_out' => $this->checkOut?->format('Y-m-d'),
            'guests' => $this->guests,
            'rooms' => $this->rooms,
        ], fn ($value) => $value !== null && $value !== '');
    }

    /** "20 Dec – 22 Dec 2026 · 2 nights", or the check-in day alone, or null. */
    public function datesLabel(): ?string
    {
        if (! $this->checkIn) {
            return null;
        }
        if (! $this->checkOut) {
            return 'From '.$this->checkIn->format('j M Y');
        }
        $nights = $this->nights();

        return $this->checkIn->format('j M').' – '.$this->checkOut->format('j M Y').' · '.$nights.' '.($nights === 1 ? 'night' : 'nights');
    }

    public function guestsLabel(): string
    {
        return $this->guests.' '.($this->guests === 1 ? 'guest' : 'guests').', '.$this->rooms.' '.($this->rooms === 1 ? 'room' : 'rooms');
    }

    /** One plain line for an email or a chat message. */
    public function summary(): string
    {
        return implode(', ', array_filter([
            $this->destination !== '' ? $this->destination : null,
            $this->datesLabel(),
            $this->guestsLabel(),
        ]));
    }

    private static function date(mixed $value): ?DateTimeImmutable
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('Asia/Kolkata'));

        return $date && $date->format('Y-m-d') === $value ? $date : null;
    }

    private static function int(mixed $value, int $min, int $max, int $default): int
    {
        if (is_int($value) || (is_string($value) && preg_match('/^\d{1,3}$/', $value))) {
            return max($min, min($max, (int) $value));
        }

        return $default;
    }
}
