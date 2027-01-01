<?php

declare(strict_types=1);

namespace App\Services\Ai;

/**
 * Puts the pieces of a streamed answer together again, for both providers: what was written so far while it arrives,
 * and at the end the very same data an answer in one piece would have.
 */
final class StreamReader
{
    private string $rest = '';

    public string $text = '';

    public bool $used = false;

    /** @var array<string, mixed>|null */
    private ?array $done = null;

    /** @var array<string, mixed> */
    private array $usage = [];

    private ?string $stop = null;

    private ?string $tool = null;

    /** @param ?\Closure(string): void $progress gets everything written so far */
    public function __construct(private readonly string $provider, private readonly ?\Closure $progress = null) {}

    public function feed(string $chunk): void
    {
        $this->rest .= $chunk;
        while (($end = strpos($this->rest, "\n")) !== false) {
            $line = rtrim(substr($this->rest, 0, $end), "\r");
            $this->rest = substr($this->rest, $end + 1);
            if (str_starts_with($line, 'data:') && is_array($event = json_decode(trim(substr($line, 5)), true))) {
                $this->used = true;
                $this->provider === 'openai' ? $this->openai($event) : $this->anthropic($event);
            }
        }
    }

    /** As the provider answers without streaming; null when it broke off. */
    public function data(): ?array
    {
        if ($this->provider === 'openai') {
            return $this->done;
        }

        return $this->stop === null ? null : ['stop_reason' => $this->stop, 'usage' => $this->usage,
            'content' => $this->tool === null ? [] : [['type' => 'tool_use', 'name' => $this->tool, 'input' => json_decode($this->text, true)]]];
    }

    private function openai(array $event): void
    {
        $type = $event['type'] ?? '';
        if ($type === 'response.output_text.delta' && is_string($event['delta'] ?? null)) {
            $this->write($event['delta']);
        } elseif (in_array($type, ['response.completed', 'response.incomplete', 'response.failed'], true) && is_array($event['response'] ?? null)) {
            $this->done = $event['response'];
        }
    }

    private function anthropic(array $event): void
    {
        switch ($event['type'] ?? '') {
            case 'message_start':
                $this->usage = (array) ($event['message']['usage'] ?? []);
                break;
            case 'content_block_start':
                if (($event['content_block']['type'] ?? '') === 'tool_use' && $this->tool === null) {
                    $this->tool = (string) $event['content_block']['name'];
                }
                break;
            case 'content_block_delta':
                if (($event['delta']['type'] ?? '') === 'input_json_delta' && is_string($event['delta']['partial_json'] ?? null)) {
                    $this->write($event['delta']['partial_json']);
                }
                break;
            case 'message_delta':
                $this->stop = $event['delta']['stop_reason'] ?? $this->stop;
                // These counts are totals, so the newest ones win.
                $this->usage = array_replace($this->usage, array_filter((array) ($event['usage'] ?? []), static fn ($v): bool => $v !== null));
                break;
        }
    }

    private function write(string $piece): void
    {
        $this->text .= $piece;
        if ($this->progress !== null) {
            rescue(fn () => ($this->progress)($this->text));
        }
    }
}
