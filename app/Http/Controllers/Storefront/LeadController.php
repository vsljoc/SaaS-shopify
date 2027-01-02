<?php

declare(strict_types=1);

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Services\LeadService;
use App\Site\Sections\SectionView;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * A visitor sends a site form (Contact, Sign-up, Stay enquiry, Custom form): design/notes/LEADS.md.
 * Without script the browser goes back to the page, at the form, with a thank-you or the errors
 * (error bag "lead_<section id>"). storefront.js sends it with fetch and gets JSON instead.
 */
class LeadController extends Controller
{
    public function __construct(private readonly LeadService $leads) {}

    public function store(Request $request, int $pageId, string $sectionId): RedirectResponse|JsonResponse
    {
        $site = tenancy()->tenant;
        abort_unless($site, 404);
        $back = $this->back($request);

        try {
            ['section' => $section, 'settings' => $settings, 'form' => $form] = $this->leads->locate($pageId, $sectionId);
            $this->leads->capture($site, $pageId, $sectionId, $request->all(), (string) $request->ip(), $back);
        } catch (ValidationException $e) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Please check the form.', 'errors' => $e->errors()], 422);
            }

            return redirect()->to($back.'#'.SectionView::anchor($section, $settings))
                ->withErrors($e->errors(), 'lead_'.$sectionId)
                ->withInput($request->only(['name', 'email', 'phone', 'message', 'service', 'date', ...array_map(static fn ($q) => $q->name(), array_filter($form->questions, static fn ($q) => $q->type !== 'photo'))]));
        }

        $thanks = $form->successText;
        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => $thanks]);
        }

        return redirect()->to($back.'#'.SectionView::anchor($section, $settings))->with('lead_sent', $sectionId);
    }

    /** The page the form was on (same host only), else the home page. */
    private function back(Request $request): string
    {
        $previous = (string) url()->previous();
        $host = parse_url($previous, PHP_URL_HOST);
        if ($host !== null && $host !== $request->getHost()) {
            return '/';
        }
        $path = (string) (parse_url($previous, PHP_URL_PATH) ?: '/');
        $query = (string) parse_url($previous, PHP_URL_QUERY);
        if (str_starts_with($path, '/forms/')) {
            return '/';
        }

        return $path.($query !== '' ? '?'.$query : '');
    }
}
