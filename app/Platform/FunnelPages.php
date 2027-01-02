<?php

declare(strict_types=1);

namespace App\Platform;

/**
 * The words of the pages that lead to a purchase: the sales page for all tools together, the services page and the prices.
 * App\Services\SalesSite shows them. As in SalesPages, no price and no plan limit is named here, and these addresses are
 * not routes, so customers' sites may use the same words.
 */
final class FunnelPages
{
    public const SALES = 'all-in-one';

    public const SERVICES = 'services';

    public const PRICING = 'pricing';

    /** What people use today => the page of the tool that does it here. */
    public const INSTEAD = [
        'online-store' => ['A store builder', 'Products, checkout, orders and shipping'],
        'inventory-management' => ['A stock sheet for the marketplaces', 'One number for every place you sell'],
        'online-booking' => ['A booking link service', 'Meeting types, your hours and reminders'],
        'ai-chatbot' => ['A chat tool on your site', 'Answers from what you teach it, and an inbox'],
        'website-builder' => ['A website builder', 'Pages, menus and forms you edit yourself'],
    ];

    /**
     * The ready-made setups of App\Services\StartSetups in the words of a buyer: picture, what it shows, and what each
     * part does for this business.
     */
    public const SETUPS = [
        'shop' => ['picture' => ['store', 'A store built on a Studio template'], 'say' => 'Shoppers buy online, and the chatbot answers the questions about delivery and returns.',
            'parts' => ['site' => 'A store with cart, checkout and an orders desk', 'chatbot' => 'A chatbot for products, delivery, payment and returns']],
        'clinic' => ['picture' => ['cal-month', 'A month of bookings in the calendar'], 'say' => 'Patients book a visit without calling, and read your hours and treatments on your site.',
            'parts' => ['booking' => 'A 20-minute consultation at your address', 'chatbot' => 'A chatbot for hours and treatments that never gives medical advice', 'site' => 'A business website in your colours']],
        'salon' => ['picture' => ['site-creative', 'A site on the Creative Portfolio template'], 'say' => 'Guests see your work and prices, then book a chair.',
            'parts' => ['booking' => 'A 45-minute appointment at your address', 'chatbot' => 'A chatbot for services, prices and moving an appointment', 'site' => 'A portfolio site for your work']],
        'coach' => ['picture' => ['book-page', 'A public booking page with meeting types'], 'say' => 'People read how you work and book a first call in their own time zone.',
            'parts' => ['booking' => 'A 30-minute first call by phone', 'chatbot' => 'A chatbot that explains your offer and suggests a call', 'site' => 'A business website with your story']],
        'restaurant' => ['picture' => ['cal-availability', 'Working hours for each day of the week'], 'say' => 'Guests reserve a table for the hours you are open and ask about the menu.',
            'parts' => ['booking' => 'A 90-minute table reservation', 'chatbot' => 'A chatbot for the menu, the hours and the way to you', 'site' => 'A business website for your menu and address']],
    ];

    /** @return list<array{0: string, 1: string}> questions people ask before they pay */
    public static function questions(): array
    {
        $name = (string) config('platform.name');
        $days = app(\App\Services\Billing\Trials::class)->days();

        return [
            ['Do you take a part of my sales?', 'No. Your buyers pay into your own payment account, and '.$name.' adds no fee to an order. Your payment provider has its own charges.'],
            ['Can I try it before I pay?', $days > 0
                ? 'Yes. Every plan can be tried for '.$days.' days without a card. The trial ends by itself and nothing is charged. It has less AI, storage and team room than the full plan.'
                : 'Yes. An account is free and asks for no card. Design your site in private first, and choose a plan when you need more.'],
            ['Will you charge my card again by yourselves?', 'No. A plan renews from the money in your '.$name.' wallet. If there is not enough in it, the plan ends. You can stop the renewal at any time.'],
            ['Can I change my plan later?', 'Yes. The time you have not used on your old plan is taken off the price of the new one.'],
            ['What happens to my work in a smaller plan?', 'Nothing is deleted. You only can’t add more than the smaller plan has.'],
            ['How can I pay?', 'In rupees, on the payment page after you created your account. What you chose is waiting there.'],
        ];
    }
}
