<?php

declare(strict_types=1);

namespace App\Shipping;

/** States and union territories of India, for addresses and shipping rules. */
final class IndianStates
{
    public const LIST = [
        'Andaman and Nicobar Islands', 'Andhra Pradesh', 'Arunachal Pradesh', 'Assam', 'Bihar', 'Chandigarh',
        'Chhattisgarh', 'Dadra and Nagar Haveli and Daman and Diu', 'Delhi', 'Goa', 'Gujarat', 'Haryana',
        'Himachal Pradesh', 'Jammu and Kashmir', 'Jharkhand', 'Karnataka', 'Kerala', 'Ladakh', 'Lakshadweep',
        'Madhya Pradesh', 'Maharashtra', 'Manipur', 'Meghalaya', 'Mizoram', 'Nagaland', 'Odisha', 'Puducherry',
        'Punjab', 'Rajasthan', 'Sikkim', 'Tamil Nadu', 'Telangana', 'Tripura', 'Uttar Pradesh', 'Uttarakhand',
        'West Bengal',
    ];

    /** The listed spelling of a state typed in any case, or null. */
    public static function canonical(?string $state): ?string
    {
        $wanted = mb_strtolower(trim((string) $state));
        foreach (self::LIST as $name) {
            if (mb_strtolower($name) === $wanted) {
                return $name;
            }
        }

        return null;
    }
}
