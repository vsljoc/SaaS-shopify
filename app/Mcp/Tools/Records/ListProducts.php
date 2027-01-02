<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Records;

use App\Mcp\Tools\AccountTool;
use App\Services\Mcp\ToolProblem;
use App\Services\SiteProductService;
use App\Support\Money;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

/** Products of a store. How many pieces are left is only told to a key that may read inventory. */
#[IsReadOnly]
final class ListProducts extends AccountTool
{
    protected const SCOPES = ['sites:read', 'inventory:read'];

    protected const SWITCH = 'products';

    protected string $name = 'list_products';

    protected string $title = 'Products of a store';

    protected string $description = 'The products of an online store with their ids, for links and product sections. With the right to read inventory also the stock of each. Read only.';

    public function __construct(private readonly SiteProductService $products) {}

    public function schema(JsonSchema $schema): array
    {
        return [
            'site_id' => $schema->string()->description('Id of an online store from list_sites.')->required(),
            'search' => $schema->string()->description('Part of a name, SKU or tag.'),
            'status' => $schema->string()->enum(['published', 'draft']),
            'stock' => $schema->string()->enum(['in', 'low', 'out'])->description('Only with the right to read inventory.'),
            'page' => $schema->integer()->description('1 for the first page.'),
        ];
    }

    protected function rules(): array
    {
        return ['site_id' => ['required', 'string'], 'search' => ['sometimes', 'string', 'max:100'], 'status' => ['sometimes', Rule::in(['published', 'draft'])],
            'stock' => ['sometimes', Rule::in(['in', 'low', 'out'])], 'page' => ['sometimes', 'integer', 'min:1', 'max:100000']];
    }

    protected function run(array $input): array
    {
        $site = $this->site($input);
        if ($site->site_type !== 'ecommerce') {
            throw new ToolProblem('This site is not an online store, so it has no products.');
        }
        $stock = $this->session()->can('inventory:read');
        if (isset($input['stock']) && ! $stock) {
            throw new ToolProblem('This key may not read inventory.');
        }
        $list = $this->products->list($this->session()->user, $site, ['q' => $input['search'] ?? '', 'status' => $input['status'] ?? '', 'stock' => $input['stock'] ?? ''], (int) ($input['page'] ?? 1), 25);

        return [
            'products' => array_map(static fn (array $p): array => [
                'id' => $p['id'], 'name' => $p['name'], 'status' => $p['status'], 'price' => Money::format($p['price_minor'], $p['currency']), 'category' => $p['category'], 'picture' => $p['thumb'],
            ] + ($stock ? ['stock' => $p['stock'], 'variants' => $p['active_variants'], 'variants_sold_out' => $p['sold_out_variants'], 'variants_low' => $p['low_variants']] : []), $list['rows']),
            'total' => $list['total'], 'page' => $list['page'], 'pages' => $list['last_page'],
        ];
    }
}
