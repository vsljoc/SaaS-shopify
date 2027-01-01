<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Services\ProductImport;
use App\Services\SiteProductService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Adding many products at once from a CSV file. */
final class ProductImportController extends Controller
{
    public function create(Request $request, string $tenantId, SiteProductService $products): View
    {
        $site = $this->store($tenantId);
        $products->ensureCanManage($request->user(), $site);

        return view('sites.products-import', ['site' => $site, 'result' => session('import')]);
    }

    public function sample(string $tenantId): StreamedResponse
    {
        $this->store($tenantId);

        return response()->streamDownload(function (): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            foreach ([ProductImport::HEADINGS,
                ['Cotton table runner', 'Handwoven, 180 by 35 cm.', '1450', '1650', 'RUN-01', '12', 'draft', '', 'handwoven, cotton', '5', '6302', '300', '', ''],
                ['Linen shirt', 'Loose fit, washed linen.', '2200', '', 'SHIRT-S', '5', 'draft', '', 'linen', '5', '6205', '250', 'Size', 'S'],
                ['Linen shirt', '', '2200', '', 'SHIRT-M', '8', '', '', '', '', '', '', 'Size', 'M'],
            ] as $line) {
                fputcsv($out, $line, escape: '');
            }
            fclose($out);
        }, 'products-sample.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function run(Request $request, string $tenantId, ProductImport $import): RedirectResponse
    {
        $site = $this->store($tenantId);
        $request->validate(['file' => ['required', 'file', 'max:4096', 'extensions:csv,txt'], 'do' => ['required', 'in:check,import']], ['file.*' => 'Choose a CSV file of up to 4 MB. In Excel: Save as, then CSV UTF-8.']);
        set_time_limit(180);
        $save = $request->input('do') === 'import';
        $result = $import->run($request->user(), $site, (string) file_get_contents($request->file('file')->getRealPath()), $save);
        $more = max(0, count($result['problems']) - 50);
        $back = redirect()->route('sites.products.import', $site->id)->with('import', ['saved' => $save, 'problems' => array_slice($result['problems'], 0, 50), 'more' => $more] + $result);

        return $save && $result['added'] + $result['updated'] > 0 ? $back->with('status', 'Import done: '.$result['added'].' added, '.$result['updated'].' updated.') : $back;
    }

    private function store(string $tenantId): Tenant
    {
        $site = Tenant::query()->findOrFail($tenantId);
        \Illuminate\Support\Facades\Gate::authorize('manage', $site);
        abort_unless($site->site_type === 'ecommerce', 404);

        return $site;
    }
}
