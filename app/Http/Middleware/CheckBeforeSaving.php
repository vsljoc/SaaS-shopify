<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Foundation\Http\Middleware\HandlePrecognitiveRequests;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use ReflectionNamedType;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets a form ask "would you accept these answers?" before it is sent, with the exact rules of the save itself
 * (resources/js/tool.js asks after each step). A question sends the header Precognition: true and the names of the
 * fields it is about. The answer is 204 when they are fine and 422 with the messages when they are not.
 *
 * A question never saves anything:
 *  - routes with a form request stop after its rules, the controller does not run;
 *  - the routes in INLINE stop inside $request->validate(). Add one only when nothing is written before that call;
 *  - every other route is not run at all and answers 204, so the save itself stays the judge. The same goes for
 *    every question of somebody who is not signed in.
 *
 * This uses Laravel's own middleware and does not extend it: Laravel moves that one, and everything that extends it,
 * in front of the session, where nobody is signed in yet.
 */
final class CheckBeforeSaving
{
    public const INLINE = [
        'calendar.pages.store', 'calendar.pages.update', 'calendar.holidays.store',
        'calendar.schedules.store', 'calendar.schedules.dates.store', 'calendar.developers.keys.store',
        'ai.assistants.store', 'ai.assistants.update',
        'inventory.items.store', 'inventory.items.update', 'inventory.items.move', 'inventory.items.cost', 'inventory.items.carry', 'inventory.reorder.times', 'inventory.low-mail',
        'inventory.bundles.store', 'inventory.bundles.update', 'inventory.places.store', 'inventory.places.update', 'inventory.places.carry', 'inventory.channels.place',
        'inventory.purchases.store', 'inventory.purchases.update', 'inventory.purchases.order', 'inventory.purchases.receive', 'inventory.suppliers.update',
        'inventory.prices.item', 'inventory.prices.rule', 'inventory.prices.listing',
        'wallet.deposit', 'wallet.withdraw', 'sites.email.update', 'admin.payment-settings.cod',
        'platform.parcels.fees.update', 'platform.parcels.person.update', 'admin.parcels.settle', 'platform.parcels.bharatship.connect', 'platform.parcels.bharatship.prices', 'platform.parcels.settle', 'platform.parcels.correct',
        'platform.shipping.update', 'platform.wallet.fee', 'platform.marketplaces.update',
        'platform.ai.models.store', 'platform.ai.models.update', 'platform.ai.overrides.store', 'platform.ai.grants', 'platform.ai.purchase-settings',
    ];

    public function __construct(private readonly HandlePrecognitiveRequests $laravel) {}

    public static function isCheck(Request $request): bool
    {
        return $request->isAttemptingPrecognition() && ! $request->isMethodSafe();
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (! self::isCheck($request)) {
            return $next($request);
        }
        $route = $request->route();
        // Only for people who are signed in: a visitor must not learn here, question by question, who has an account.
        $asks = $request->user() !== null && trim((string) $request->header('Precognition-Validate-Only')) !== '';
        if ($route !== null && $asks && $this->hasFormRequest($route)) {
            return $this->laravel->handle($request, $next);
        }
        if ($route !== null && $asks && in_array($route->getName(), self::INLINE, true)) {
            $request->attributes->set('precognitive', true);
            $restore = $this->letHelpersValidate();
            try {
                $response = $next($request);
            } finally {
                $restore();
            }
            $response->headers->set('Precognition', 'true');

            return $response->setVary('Precognition', false);
        }

        return response()->noContent(204, ['Precognition' => 'true', 'Vary' => 'Precognition']);
    }

    /**
     * The first $request->validate() that has none of the asked fields is a helper, such as the one that finds the
     * workspace. Laravel would answer "fine" there; here it validates as usual and the controller goes on to the
     * rules the question is about.
     */
    private function letHelpersValidate(): Closure
    {
        $laravel = Closure::bind(static fn (): Closure => Request::$macros['validate'], null, Request::class)();
        Request::macro('validate', function (array $rules, ...$params) use ($laravel) {
            /** @var Request $this */
            return $this->filterPrecognitiveRules($rules) === []
                ? validator($this->all(), $rules, ...$params)->validate()
                : $laravel->call($this, $rules, ...$params);
        });

        return static fn () => Request::macro('validate', $laravel);
    }

    private function hasFormRequest(Route $route): bool
    {
        foreach ($route->signatureParameters() as $parameter) {
            $type = $parameter->getType();
            if ($type instanceof ReflectionNamedType && is_subclass_of($type->getName(), FormRequest::class)) {
                return true;
            }
        }

        return false;
    }
}
