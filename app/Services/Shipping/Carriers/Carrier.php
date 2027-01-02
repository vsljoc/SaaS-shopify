<?php

declare(strict_types=1);

namespace App\Services\Shipping\Carriers;

use App\Models\Shipping\CourierAccount;
use App\Models\Shipping\Parcel;

/** One courier, always with the keys of one seller. Every method may throw CourierFailed. */
interface Carrier
{
    /** Do the keys work? Nothing is booked to find out. */
    public function check(CourierAccount $account): void;

    /** The pickup places saved at the courier. @return list<array{id: string, name: string, pincode: string}> */
    public function places(CourierAccount $account): array;

    /** The services for this parcel. An empty list: this courier offers no choice. @return list<Option> */
    public function options(CourierAccount $account, Consignment $c): array;

    /** Does it deliver there? Null when the courier cannot be asked. */
    public function serves(CourierAccount $account, string $pincode, bool $cod): ?bool;

    /** Books it. Numbers needed to search later are written down with $parcel->remember() before the booking is sent. */
    public function book(CourierAccount $account, Parcel $parcel, Consignment $c): Booking;

    /** After an unclear answer: the booking, or null when the courier surely has none. Throws UNSURE when it cannot tell. */
    public function find(CourierAccount $account, Parcel $parcel): ?Booking;

    /** True when book() may be called again after find() said null, without a second parcel. */
    public function repeats(): bool;

    /** @param list<Parcel> $parcels at most batch() @return array<string, Tracking> by tracking number; what is unknown there is left out */
    public function track(CourierAccount $account, array $parcels): array;

    public function batch(): int;

    public function cancel(CourierAccount $account, Parcel $parcel): void;

    public function label(CourierAccount $account, Parcel $parcel): Label;
}
