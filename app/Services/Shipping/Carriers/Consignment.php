<?php

declare(strict_types=1);

namespace App\Services\Shipping\Carriers;

use Carbon\CarbonImmutable;

/** What goes into the parcel and where: read from the order at the moment of booking, never stored with the parcel. */
final readonly class Consignment
{
    /** @param list<array{name: string, sku: string, quantity: int, minor: int, hsn: string}> $items */
    public function __construct(
        public string $reference, public CarbonImmutable $orderedAt,
        public string $name, public string $phone, public string $email, public string $address, public string $city, public string $state, public string $pincode,
        public array $items, public int $valueMinor, public int $codMinor,
        public int $grams, public int $length, public int $width, public int $height, public ?string $option = null,
    ) {}

    public function isCod(): bool
    {
        return $this->codMinor > 0;
    }

    public function rupees(int $minor): float
    {
        return round($minor / 100, 2);
    }

    public function kilos(): float
    {
        return round(max(1, $this->grams) / 1000, 3);
    }

    public function pieces(): int
    {
        return max(1, array_sum(array_column($this->items, 'quantity')));
    }

    public function contents(int $most = 200): string
    {
        return mb_substr(implode(', ', array_map(static fn (array $i): string => $i['quantity'].' x '.$i['name'], $this->items)) ?: 'Goods', 0, $most);
    }

    public function hsn(): string
    {
        foreach ($this->items as $item) {
            if ($item['hsn'] !== '') {
                return $item['hsn'];
            }
        }

        return '';
    }

    /** The address in lines of at most $size characters, cut between words. @return list<string> exactly $lines of them */
    public static function lines(string $address, int $size, int $lines): array
    {
        $left = trim((string) preg_replace('/\s+/u', ' ', $address));
        $out = [];
        for ($i = 0; $i < $lines; $i++) {
            $part = mb_substr($left, 0, $size);
            if (mb_strlen($left) > $size && ($cut = mb_strrpos($part, ' ')) > 0) {
                $part = mb_substr($part, 0, $cut);
            }
            $out[] = $part;
            $left = trim(mb_substr($left, mb_strlen($part)));
        }

        return $out;
    }
}
