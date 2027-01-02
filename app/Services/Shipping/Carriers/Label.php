<?php

declare(strict_types=1);

namespace App\Services\Shipping\Carriers;

/** A label to print: an address at the courier, or the file itself. With neither, the tool draws one. */
final readonly class Label
{
    public function __construct(public ?string $url = null, public ?string $pdf = null) {}
}
