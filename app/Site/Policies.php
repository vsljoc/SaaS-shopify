<?php

declare(strict_types=1);

namespace App\Site;

/**
 * The pages a payment gateway asks for before it approves a website: terms, privacy, refunds, delivery and contact.
 * One text for the platform itself and one for the sites on it, filled in with who runs it. They say what the software
 * really does; a page the owner publishes at the same address always comes first.
 */
final class Policies
{
    public const TITLES = [
        'terms' => 'Terms and conditions', 'privacy-policy' => 'Privacy policy', 'refund-policy' => 'Refunds and cancellations',
        'shipping-policy' => 'Shipping and delivery', 'contact-us' => 'Contact us',
    ];

    /** What has to be known about the business before the pages can be shown. */
    public const NEEDED = ['legal_name' => 'Legal name', 'address' => 'Address', 'email' => 'Email address', 'phone' => 'Phone number'];

    /** @param array<string, mixed> $who @return list<string> names of what is missing */
    public static function missing(array $who): array
    {
        return array_values(array_filter(self::NEEDED, static fn (string $key): bool => blank($who[$key] ?? null), ARRAY_FILTER_USE_KEY));
    }

    /** @param array<string, mixed> $who @return ?array{title: string, sections: list<array{0: string, 1: list<string>}>, contact: array<string, string>, changed: ?string} */
    public static function page(string $slug, string $kind, string $brand, array $who): ?array
    {
        if (! isset(self::TITLES[$slug]) || self::missing($who) !== [] || ($kind === 'website' && $slug === 'shipping-policy')) {
            return null;
        }
        $sections = match ($slug) {
            'terms' => $kind === 'platform' ? self::platformTerms($brand, $who) : self::siteTerms($brand, $who, $kind),
            'privacy-policy' => $kind === 'platform' ? self::platformPrivacy($brand, $who) : self::sitePrivacy($brand, $who, $kind),
            'refund-policy' => $kind === 'platform' ? self::platformRefunds($brand, $who) : self::siteRefunds($brand, $who, $kind),
            'shipping-policy' => $kind === 'platform' ? self::platformDelivery($brand) : self::siteDelivery($who),
            default => [],
        };

        return ['title' => self::TITLES[$slug], 'sections' => $sections, 'changed' => $who['changed'] ?? null, 'contact' => array_filter([
            'Business' => (string) $who['legal_name'], 'Address' => (string) $who['address'], 'Email' => (string) $who['email'], 'Phone' => (string) $who['phone'],
            'Hours' => (string) ($who['hours'] ?? ''), 'GSTIN' => (string) ($who['gstin'] ?? ''), 'Complaints' => (string) ($who['officer'] ?? ''),
        ], 'filled')];
    }

    private static function days(mixed $n): string
    {
        return (int) $n === 1 ? '1 day' : (int) $n.' days';
    }

    private static function law(array $who): array
    {
        return ['Law and courts', ['These terms follow the laws of India.'.(filled($who['city'] ?? null) ? ' Disputes go to the courts of '.$who['city'].', unless the law gives you the right to another court.' : '')]];
    }

    private static function platformTerms(string $brand, array $who): array
    {
        return [
            ['Who you deal with', [$brand.' is run by '.$who['legal_name'].', '.$who['address'].'. By creating an account you agree to these terms.']],
            ['What you get', [$brand.' is software you use in the browser to run online stores, websites, stock, bookings and customer chat. What you can use, and how much of it, depends on your plan. Each plan and its price is shown before you pay.']],
            ['Your account', ['Give a working email address and keep your password to yourself. You answer for what is done with your account and by the people you invite to your sites. You have to be 18 or older, or have the consent of a parent or guardian.']],
            ['Your content and your customers', ['What you put on your sites stays yours. You allow us to store and show it so that the service works. You are the seller towards your own customers: products, prices, taxes, delivery, refunds and the information the law asks for are your responsibility.']],
            ['What is not allowed', ['Do not sell or show anything illegal, counterfeit or stolen, or anything that the payment providers forbid. Do not copy the work of others, send spam, spread malware, collect data by deceit, or try to get into accounts and systems that are not yours. We can suspend a site or account that does, and we say why.']],
            ['Prices and payment', ['Prices are in Indian rupees. Plans are paid in advance for a month or a year, from your wallet or through a payment gateway. A plan renews from your wallet until you stop it under Billing. If the price of a plan changes, the new price counts from your next period.']],
            ['Payments from your own customers', ['Money your customers pay goes through your own account at the payment gateway you connect, and straight to you. We do not hold it. The terms of that gateway are between you and it.']],
            ['Stopping', ['You can stop your plan at any time; it runs until the period you paid for ends. We can end the service for an account that breaks these terms or stays unpaid.']],
            ['Availability and liability', ['We work to keep the service running and safe, but we cannot promise that it is never interrupted. As far as the law allows, we are not liable for lost profit or indirect damage, and our liability is limited to what you paid us in the 12 months before the damage.']],
            ['Changes', ['When these terms change in a way that matters to you, we tell you by email or in the tool before the change counts.']],
            self::law($who),
        ];
    }

    private static function platformPrivacy(string $brand, array $who): array
    {
        return [
            ['Who is responsible', [$who['legal_name'].' decides how the data of '.$brand.' accounts is used. For the customers of a site made with '.$brand.', the owner of that site is responsible and we work on their behalf.']],
            ['What we keep', ['Your name, email address and password (stored so that nobody can read it), your address if you enter it, what you put on your sites, your plan, invoices and wallet movements, and technical records such as IP address and time of sign-in that keep accounts safe.']],
            ['What we do not keep', ['Card numbers, UPI PINs and bank passwords never reach our servers. You enter them at the payment gateway.']],
            ['What we use it for', ['To run the service, take payments, send emails about your account, answer your questions, prevent misuse and keep the records the law asks for. We do not sell personal data.']],
            ['Who receives it', ['Only those who are needed for the service: our hosting and email providers, the payment gateway you pay with, and services you connect or switch on yourself, such as a marketplace, a calendar or an AI provider for the chat assistant. Authorities receive data when the law requires it.']],
            ['Cookies', ['We use cookies that are needed to keep you signed in, to protect forms and to remember your settings.']],
            ['How long', ['As long as your account exists. Invoices and payment records are kept for as long as tax law asks. Other data is deleted after the account is closed.']],
            ['Your rights', ['You can see and correct your data in your account. You can ask us for a copy, for correction or for deletion, and take back a consent, under the Digital Personal Data Protection Act, 2023. Write to '.$who['email'].'.']],
            ['Complaints', [(filled($who['officer'] ?? null) ? $who['officer'].' looks after complaints about personal data. ' : '').'Write to '.$who['email'].' or call '.$who['phone'].'. If our answer does not help, you can turn to the Data Protection Board of India.']],
        ];
    }

    private static function platformRefunds(string $brand, array $who): array
    {
        $days = (int) ($who['refund_days'] ?? 7);

        return [
            ['Cancelling', ['You can stop the renewal of your plan at any time under Billing. You keep everything in your plan until the period you paid for ends. Nothing is charged after that.']],
            ['Refunds', [$days > 0 ? 'If '.$brand.' is not right for you, write to us within '.self::days($days).' of the first payment for a plan and we give the whole amount back. Later payments for a started month or year are not refunded, unless the law says otherwise or the service did not work because of us.' : 'Payments for a started month or year are not refunded, unless the law says otherwise or the service did not work because of us.',
                'AI credits and one-time services that were used or carried out are not refunded.']],
            ['Changing to another plan', ['When you change your plan, the unused time of the old one is taken off the price. What is left over goes into your wallet.']],
            ['Money in your wallet', ['You can ask for money in your wallet to be paid out under Wallet.']],
            ['Paid twice, or paid and nothing happened', ['Write to us with the payment number. We check it with the payment gateway and give back what was paid too much.']],
            ['How long it takes', ['We decide within 2 working days. Refunds go back the way you paid; banks usually need 5 to 7 working days to show them.']],
            ['How to ask', ['Write to '.$who['email'].' from the email address of your account, or call '.$who['phone'].'.']],
        ];
    }

    private static function platformDelivery(string $brand): array
    {
        return [
            ['Nothing is posted', [$brand.' is software used online. No goods are shipped and there are no delivery charges.']],
            ['When you can use it', ['Your plan, add-ons and credits are switched on as soon as the payment is confirmed, usually within a minute. Confirmation is shown on the screen and under Billing. If a bank or gateway confirms later, your plan starts at that moment.']],
            ['If it does not start', ['If nothing has happened an hour after you paid, write to us with the payment number and we look into it.']],
        ];
    }

    private static function siteTerms(string $brand, array $who, string $kind): array
    {
        $sells = $kind === 'store';

        return array_values(array_filter([
            ['Who you deal with', [$brand.' is run by '.$who['legal_name'].', '.$who['address'].'. By using this website you agree to these terms.']],
            $sells ? ['Orders', ['When you place an order you make us an offer to buy. We accept it when we confirm the order. If something is sold out or was shown with an obvious mistake, we tell you and give back what you paid.']] : ['Using this website', ['You may look at this website and contact us through it. What you send us has to be true and lawful.']],
            $sells ? ['Prices and payment', ['Prices are in Indian rupees. Delivery charges, and a fee for cash on delivery if there is one, are shown before you order. Online payments are handled by a payment gateway; we do not see or keep your card number or UPI PIN.']] : ['Bookings and payments', ['If a booking or service costs something, the price is shown before you confirm it. Online payments are handled by a payment gateway; we do not see or keep your card number or UPI PIN.']],
            $sells ? ['Your account', ['Keep your password to yourself and your address up to date. Tell us if you think somebody else uses your account.']] : null,
            ['Content', ['Texts, pictures and logos on this website belong to us or are used with permission. Please ask before you use them.']],
            ['Liability', ['Nothing here limits the rights the law gives you as a consumer. Beyond that, we are liable only for damage we caused on purpose or by gross negligence.']],
            self::law($who),
        ]));
    }

    private static function sitePrivacy(string $brand, array $who, string $kind): array
    {
        $sells = $kind === 'store';

        return [
            ['Who is responsible', [$who['legal_name'].', '.$who['address'].', decides how personal data on this website is used.']],
            ['What we keep', [$sells ? 'Your name, email address, phone number and delivery address, what you ordered, and how you paid. If you create an account, your password is stored so that nobody can read it.' : 'What you enter in our forms or when you book, such as your name, email address, phone number and message.']],
            ['What we do not keep', ['Card numbers, UPI PINs and bank passwords. You enter them at the payment gateway.']],
            ['What we use it for', [($sells ? 'To deliver your order, answer your questions, handle returns' : 'To answer you, carry out your booking').' and keep the records the law asks for. We do not sell personal data.']],
            ['Who receives it', [($sells ? 'The courier that delivers your order, the' : 'The').' payment gateway you pay with, and the company that runs the software of this website ('.config('platform.name').').']],
            ['Cookies', ['This website uses cookies that it needs to work, for example to remember your '.($sells ? 'cart and sign-in' : 'visit').'.']],
            ['Your rights', ['You can ask for a copy, for correction or for deletion of your data, and take back a consent, under the Digital Personal Data Protection Act, 2023. Write to '.$who['email'].'.']],
            ['Complaints', [(filled($who['officer'] ?? null) ? $who['officer'].' looks after complaints. ' : '').'Write to '.$who['email'].' or call '.$who['phone'].'.']],
        ];
    }

    private static function siteRefunds(string $brand, array $who, string $kind): array
    {
        $time = ['How long it takes', ['We refund within 2 working days after we agreed to it. Online payments go back the way you paid; banks usually need 5 to 7 working days to show them.'.($kind === 'store' ? ' For cash on delivery we ask for your bank account or UPI ID.' : '')]];
        $ask = ['How to ask', ['Write to '.$who['email'].' or call '.$who['phone'].($kind === 'store' ? ' with your order number.' : '.')]];
        if ($kind !== 'store') {
            return [['Cancelling a booking', ['You can cancel with the link in your confirmation or by contacting us. If you paid, we give back what the conditions shown at booking say, and the whole amount if we cancel.']], $time, $ask];
        }
        $days = (int) ($who['return_days'] ?? 7);

        return [
            ['Cancelling an order', ['You can cancel an order until it is shipped. We then give back everything you paid.']],
            ['Returns', [$days > 0 ? 'You can return an item within '.self::days($days).' of delivery if it is unused and in its original packing. Items made to order, perishable goods and opened hygiene products can only be returned if they are faulty.' : 'We do not take back items you no longer want. Faulty, damaged or wrong items are different: see below.']],
            ['Faulty, damaged or wrong items', ['Tell us within '.self::days(max($days, 7)).' of delivery, if you can with a photo. We replace the item or give your money back, and pay for the return.']],
            ['Return costs', [($who['return_paid_by'] ?? 'buyer') === 'seller' ? 'We pay for returns.' : 'If you changed your mind, you pay for sending the item back.']],
            $time, $ask,
        ];
    }

    private static function siteDelivery(array $who): array
    {
        $ship = (int) ($who['dispatch_days'] ?? 2);
        $road = (int) ($who['delivery_days'] ?? 7);

        return [
            ['Where we deliver', ['We deliver to the PIN codes that the checkout accepts. It tells you before you pay.']],
            ['How long it takes', ['We hand orders to the courier within '.self::days(max(1, $ship)).' and they usually arrive within '.self::days(max(1, $road)).' after that. Public holidays and remote places can take longer.']],
            ['What it costs', ['The delivery charge is shown at the checkout before you order.']],
            ['Following your order', ['Once your order is shipped, you find the courier and the tracking number on your order page.']],
            ['If it does not arrive', ['Write to '.$who['email'].' or call '.$who['phone'].'. If a parcel is lost, we send it again or give your money back.']],
        ];
    }
}
