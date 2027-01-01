<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Routing\Redirector;

/** One product of a CSV file, checked with the very rules of the product form. Who imports was asked before. */
final class ImportedProduct extends SiteProductRequest
{
    /** @param array<string, mixed> $fields as the form would send them @return array<string, mixed> for SiteProductService */
    public static function check(array $fields): array
    {
        $request = self::create('/', 'POST', $fields);
        $request->setContainer(app())->setRedirector(app(Redirector::class));
        $request->validateResolved();

        return $request->product();
    }

    public function authorize(): bool
    {
        return true;
    }
}
