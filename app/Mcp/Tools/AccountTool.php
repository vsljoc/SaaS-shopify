<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Services\Mcp\McpKeys;
use App\Services\Mcp\McpSession;
use App\Services\Mcp\ToolProblem;
use App\Services\ToolSwitches;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Every tool of the AI connector. A tool names the right it needs (SCOPES: one of them is enough) and the platform
 * tool it belongs to (SWITCH), and does its work in run(). Without the right, or while the platform tool is switched
 * off, the tool is not listed and cannot be called.
 *
 * Rules for a new tool: get the site from $this->session()->site() and nowhere else; never return keys, payment
 * credentials or payout details; and orders, stock and wallet are read only, so no tool may change them
 * (McpKeysTest checks the list).
 */
abstract class AccountTool extends Tool
{
    /** @var list<string> */
    protected const SCOPES = [];

    protected const SWITCH = null;

    /** @return array<string, mixed> validation rules of the arguments; other arguments are refused */
    abstract protected function rules(): array;

    /** @param array<string, mixed> $input checked arguments */
    abstract protected function run(array $input): array;

    /** Both when tools are listed and before one is called. */
    final public function shouldRegister(ToolSwitches $switches): bool
    {
        $session = request()->attributes->get(McpSession::class);

        return $session instanceof McpSession
            && array_filter(static::SCOPES, $session->can(...)) !== []
            && (static::SWITCH === null || $switches->on(static::SWITCH));
    }

    final public function handle(Request $request, McpKeys $keys): Response
    {
        $ok = false;
        try {
            $answer = Response::json($this->run($this->checked($request->all())));
            $ok = true;
        } catch (ToolProblem $problem) {
            $answer = Response::error($problem->getMessage());
        } catch (ValidationException $failure) {
            $lines = [];
            foreach (array_slice($failure->errors(), 0, 12, true) as $field => $messages) {
                $lines[] = $field.': '.($messages[0] ?? 'Check this value.');
            }
            $answer = Response::error("Nothing was changed.\n".implode("\n", $lines));
        } catch (ModelNotFoundException) {
            $answer = Response::error('There is nothing with this id that you can use.');
        } catch (HttpExceptionInterface $refused) {
            $answer = Response::error($refused->getStatusCode() === 409 && $refused->getMessage() !== '' ? $refused->getMessage() : 'This is not possible here with your rights.');
        } catch (Throwable $failure) {
            // Never the message: it can hold queries and paths. Not thrown on either, as that shows it in debug mode.
            report($failure);
            $answer = Response::error('Something went wrong on our side. Try again in a moment.');
        }
        $site = $request->get('site_id');
        if ($ok && ($this->annotations()['readOnlyHint'] ?? false) !== true) {
            $tenant = $this->reached && is_string($site) ? rescue(fn () => \App\Models\Tenant::query()->find($site), null, false) : null;
            app(\App\Services\AuditLog::class)->add('mcp.'.$this->name(), 'By a connected AI app: '.\Illuminate\Support\Str::headline($this->name()), $tenant, $this->session()->user);
        }
        rescue(fn () => $keys->record($this->session(), $this->name(), $this->reached && is_string($site) ? $site : null, $ok, request()->ip()));

        return $answer;
    }

    /** The site was this key's own, so its id may go in the list of used tools. */
    private bool $reached = false;

    final protected function session(): McpSession
    {
        return request()->attributes->get(McpSession::class) ?? throw new ToolProblem('This connection has no key.');
    }

    /** The site named by "site_id", if this key reaches it. */
    final protected function site(array $input): \App\Models\Tenant
    {
        $site = $this->session()->site($input['site_id']);
        $this->reached = true;

        return $site;
    }

    private function checked(array $input): array
    {
        $rules = $this->rules();
        $known = array_unique(array_map(static fn (string $key): string => explode('.', $key)[0], array_keys($rules)));
        if (($unknown = array_diff(array_keys($input), $known)) !== []) {
            throw new ToolProblem('This tool has no argument "'.mb_substr((string) reset($unknown), 0, 60).'". It takes: '.(implode(', ', $known) ?: 'none').'.');
        }

        return Validator::make($input, $rules)->validate();
    }
}
