<?php

declare(strict_types=1);

namespace App\Platform;

use App\Services\Shipping\Carriers\BharatShip;
use App\Services\Shipping\Carriers\BlueDart;
use App\Services\Shipping\Carriers\Carrier;
use App\Services\Shipping\Carriers\Delhivery;
use App\Services\Shipping\Carriers\Dtdc;
use App\Services\Shipping\Carriers\Ekart;
use App\Services\Shipping\Carriers\Ithink;
use App\Services\Shipping\Carriers\NimbusPost;
use App\Services\Shipping\Carriers\Shadowfax;
use App\Services\Shipping\Carriers\Shiprocket;

/**
 * The couriers a seller can connect with an account of their own. Each has its own switch in ToolCatalog, "parcels.<key>".
 *
 *  about    one line under its name
 *  tried    false: written from a copy of its documentation, so it starts off until it was tried with a real account
 *  place    how the pickup place is named: "typed" (as registered there), "list" (chosen after connecting), "address" (the address is enough),
 *           "ours" (the address is registered in the platform's account)
 *  test     it has a test system
 *  services what the seller can choose for all parcels: value => words
 *  rates    it offers several couriers with prices
 *  push     it can tell us about news at an address of ours
 *  steps    how the seller gets the keys
 *  fields   what the seller enters: name => label, type (text, password), hint, optional, rules
 */
final class CourierCatalog
{
    private const EMAIL = ['label' => 'Email of the API user', 'type' => 'email', 'rules' => ['email', 'max:190']];

    private const PASSWORD = ['label' => 'Password of the API user', 'type' => 'password', 'rules' => ['max:200']];

    private const GSTIN = ['label' => 'Your GSTIN', 'type' => 'text', 'optional' => true, 'rules' => ['regex:/^[0-9]{2}[A-Z0-9]{13}$/']];

    /**
     * The platform's own account (App\Services\Shipping\OwnCourier). Sellers need none, and pay the delivery from their wallet.
     * They and their shoppers know it as a service of ours: who is behind it (BharatShip) is shown to the platform owner only,
     * so the key and the name here never say it, and what comes from there goes through veil().
     */
    public const OURS = 'studio';

    public const OURS_NAME = 'Studio Courier';

    /** A text from the company behind our courier, without its name and addresses. */
    public static function veil(string $said): string
    {
        return (string) preg_replace('#(?:https?://)?(?:[a-z0-9\-]+\.)*bharat[\s_\-]*ship(?:\.[a-z]{2,}(?:/\S*)?)?#i', self::OURS_NAME, $said);
    }

    private const LIST = [
        self::OURS => [
            'label' => self::OURS_NAME, 'class' => BharatShip::class, 'about' => 'Our own delivery service. No courier account needed. Compare couriers and pay each delivery from your wallet.', 'tried' => false, 'place' => 'ours', 'rates' => true, 'steps' => [], 'fields' => [],
        ],
        'delhivery' => [
            'label' => 'Delhivery', 'class' => Delhivery::class, 'about' => 'Your own Delhivery One account.', 'tried' => true, 'place' => 'typed', 'test' => true,
            'services' => ['Surface' => 'Surface (cheaper)', 'Express' => 'Express (faster)'], 'push' => true,
            'steps' => ['Sign in at Delhivery One and open Settings → API setup. Copy the API token there.', 'Your client name is shown in the same place, and in the contract with Delhivery.', 'Open Settings → Pickup locations and copy the name of your warehouse exactly, with the same capital letters.'],
            'fields' => [
                'token' => ['label' => 'API token', 'type' => 'password', 'rules' => ['max:200']],
                'client' => ['label' => 'Client name', 'type' => 'text', 'hint' => 'As Delhivery registered you.', 'rules' => ['max:120']],
                'gstin' => self::GSTIN,
            ],
        ],
        'shiprocket' => [
            'label' => 'Shiprocket', 'class' => Shiprocket::class, 'about' => 'Many couriers behind one account, with prices to compare.', 'tried' => true, 'place' => 'list', 'rates' => true, 'push' => true,
            'steps' => ['In Shiprocket open Settings → API → Add new API user.', 'Give it an email address that is not the one you sign in with. The password comes to that address, or is shown there.', 'Add at least one pickup address under Settings → Pickup addresses.'],
            'fields' => ['email' => self::EMAIL, 'password' => self::PASSWORD],
        ],
        'nimbuspost' => [
            'label' => 'NimbusPost', 'class' => NimbusPost::class, 'about' => 'Many couriers behind one account, with prices to compare.', 'tried' => true, 'place' => 'address', 'rates' => true,
            'steps' => ['In NimbusPost open Settings → API and make API access details.', 'Copy the email and the password shown there.'],
            'fields' => ['email' => self::EMAIL, 'password' => self::PASSWORD],
        ],
        'ithink' => [
            'label' => 'iThink Logistics', 'class' => Ithink::class, 'about' => 'Many couriers behind one account, with prices to compare.', 'tried' => true, 'place' => 'list', 'rates' => true, 'test' => true,
            'steps' => ['In the iThink panel open Settings → API and copy the access token and the secret key.', 'Add at least one warehouse there. New warehouses are approved by iThink first.'],
            'fields' => [
                'access_token' => ['label' => 'Access token', 'type' => 'password', 'rules' => ['max:200']],
                'secret_key' => ['label' => 'Secret key', 'type' => 'password', 'rules' => ['max:200']],
            ],
        ],
        'shadowfax' => [
            'label' => 'Shadowfax', 'class' => Shadowfax::class, 'about' => 'Your own Shadowfax account.', 'tried' => true, 'place' => 'address', 'test' => true, 'push' => true,
            'steps' => ['Ask your contact at Shadowfax for an API token for "marketplace" orders. They send one for testing and one for real parcels.'],
            'fields' => ['token' => ['label' => 'API token', 'type' => 'password', 'rules' => ['max:200']], 'gstin' => self::GSTIN],
        ],
        'ekart' => [
            'label' => 'Ekart', 'class' => Ekart::class, 'about' => 'Your own Ekart Elite account.', 'tried' => false, 'place' => 'list',
            'steps' => ['In Ekart Elite open Settings → API and copy the client ID, the user name and the password.', 'Add your pickup address there, with a short name.'],
            'fields' => [
                'client_id' => ['label' => 'Client ID', 'type' => 'text', 'rules' => ['max:120']], 'username' => ['label' => 'User name', 'type' => 'text', 'rules' => ['max:120']],
                'password' => ['label' => 'Password', 'type' => 'password', 'rules' => ['max:200']], 'gstin' => ['optional' => false, 'hint' => 'Ekart needs it for every parcel.'] + self::GSTIN,
            ],
        ],
        'bluedart' => [
            'label' => 'Blue Dart', 'class' => BlueDart::class, 'about' => 'Your own Blue Dart contract.', 'tried' => false, 'place' => 'address', 'test' => true,
            'services' => ['A' => 'Apex (air)', 'E' => 'Surface', 'D' => 'Domestic Priority'],
            'steps' => ['Ask your Blue Dart contact for API access. You get a login ID, a licence key, your area and your customer code.', 'Make an app at apigateway.bluedart.com to get a client ID and a client secret.'],
            'fields' => [
                'client_id' => ['label' => 'Client ID', 'type' => 'text', 'rules' => ['max:200']], 'client_secret' => ['label' => 'Client secret', 'type' => 'password', 'rules' => ['max:200']],
                'login_id' => ['label' => 'Login ID', 'type' => 'text', 'rules' => ['max:60']], 'licence_key' => ['label' => 'Licence key for booking', 'type' => 'password', 'rules' => ['max:200']],
                'tracking_key' => ['label' => 'Licence key for tracking', 'type' => 'password', 'optional' => true, 'hint' => 'Only when Blue Dart gave you another one for tracking.', 'rules' => ['max:200']],
                'area' => ['label' => 'Area', 'type' => 'text', 'hint' => 'Three letters, such as BOM.', 'rules' => ['regex:/^[A-Z]{3}$/']], 'customer_code' => ['label' => 'Customer code', 'type' => 'text', 'rules' => ['max:20']],
            ],
        ],
        'dtdc' => [
            'label' => 'DTDC', 'class' => Dtdc::class, 'about' => 'Your own DTDC contract.', 'tried' => false, 'place' => 'address', 'test' => true,
            'services' => ['GROUND EXPRESS' => 'Ground Express', 'B2C SMART EXPRESS' => 'B2C Smart Express', 'PRIORITY' => 'Priority'],
            'steps' => ['Ask your DTDC branch for API access. You get an API key and your customer code for booking.', 'Ask for the user name and the password of the tracking service too. They are not the same.'],
            'fields' => [
                'api_key' => ['label' => 'API key', 'type' => 'password', 'rules' => ['max:200']], 'customer_code' => ['label' => 'Customer code', 'type' => 'text', 'rules' => ['max:20']],
                'tracking_user' => ['label' => 'User name for tracking', 'type' => 'text', 'rules' => ['max:120']], 'tracking_password' => ['label' => 'Password for tracking', 'type' => 'password', 'rules' => ['max:200']],
                'commodity_id' => ['label' => 'Commodity number', 'type' => 'text', 'optional' => true, 'hint' => 'From the list DTDC gave you, for what you sell.', 'rules' => ['regex:/^[0-9]{1,6}$/']],
            ],
        ],
    ];

    /** @return array<string, array<string, mixed>> */
    public static function all(): array
    {
        return self::LIST;
    }

    public static function find(string $key): ?array
    {
        return self::LIST[$key] ?? null;
    }

    public static function carrier(string $key): Carrier
    {
        return app(self::LIST[$key]['class']);
    }
}
