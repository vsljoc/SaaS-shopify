<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Ai\ChatPlayground;
use App\Services\Ai\KnowledgeMatch;
use App\Services\Ai\StreamReader;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

final class StreamReaderTest extends TestCase
{
    private function event(array $data): string
    {
        return 'event: '.$data['type']."\r\ndata: ".json_encode($data, JSON_UNESCAPED_UNICODE)."\r\n\r\n";
    }

    public function test_an_anthropic_stream_cut_anywhere_gives_the_same_as_an_answer_in_one_piece(): void
    {
        $stream = $this->event(['type' => 'message_start', 'message' => ['usage' => ['input_tokens' => 20, 'cache_read_input_tokens' => 5, 'output_tokens' => 1]]])
            .$this->event(['type' => 'content_block_start', 'index' => 0, 'content_block' => ['type' => 'tool_use', 'name' => 'reply', 'input' => []]]).$this->event(['type' => 'ping']);
        foreach (mb_str_split('{"answer":"Ja, für 2 €"}', 3) as $part) {
            $stream .= $this->event(['type' => 'content_block_delta', 'index' => 0, 'delta' => ['type' => 'input_json_delta', 'partial_json' => $part]]);
        }
        $early = $stream;
        $stream .= $this->event(['type' => 'message_delta', 'delta' => ['stop_reason' => 'tool_use'], 'usage' => ['output_tokens' => 44]]).$this->event(['type' => 'message_stop']);
        foreach ([1, 7, 4096] as $size) {
            $seen = [];
            $reader = new StreamReader('anthropic', function (string $text) use (&$seen): void {
                $seen[] = $text;
            });
            foreach (str_split($stream, $size) as $chunk) {
                $reader->feed($chunk);
            }
            $this->assertSame(['stop_reason' => 'tool_use', 'usage' => ['input_tokens' => 20, 'cache_read_input_tokens' => 5, 'output_tokens' => 44],
                'content' => [['type' => 'tool_use', 'name' => 'reply', 'input' => ['answer' => 'Ja, für 2 €']]]], $reader->data());
            $this->assertSame('{"a', $seen[0]);
            $this->assertSame('{"answer":"Ja, für 2 €"}', end($seen));
        }
        $broken = new StreamReader('anthropic');
        $broken->feed($early);
        $this->assertNull($broken->data());
    }

    public function test_an_openai_stream_ends_with_the_whole_response(): void
    {
        $reader = new StreamReader('openai');
        $reader->feed($this->event(['type' => 'response.output_text.delta', 'delta' => '{"a']).$this->event(['type' => 'response.output_text.delta', 'delta' => '":1}']));
        $this->assertSame('{"a":1}', $reader->text);
        $this->assertNull($reader->data());
        $reader->feed($this->event(['type' => 'response.completed', 'response' => ['status' => 'completed', 'usage' => ['output_tokens' => 3]]]));
        $this->assertSame('completed', $reader->data()['status']);
    }

    public function test_nothing_is_shown_before_its_quotes_are_checked(): void
    {
        $chat = (new ReflectionClass(ChatPlayground::class))->newInstanceWithoutConstructor();
        $sources = [['source_id' => 's1', 'version_id' => 'v1', 'title' => 'Policy', 'text' => 'Check-in starts at 2 pm.']];
        $json = fn (string $quote): string => json_encode(['answered' => true, 'kind' => 'answer', 'citations' => [['source_id' => 's1', 'quote' => $quote]], 'answer' => "From 2 pm, \"sharp\" 😀 see you"]);
        $shown = [];
        $good = $json('Check-in starts at 2 pm.');
        for ($i = 1; $i <= strlen($good); $i++) {
            if (($text = $chat->draft(substr($good, 0, $i), $sources)) !== null) {
                $this->assertStringStartsWith($text, "From 2 pm, \"sharp\" 😀 see you");
                $shown[] = $text;
            }
        }
        $this->assertSame('F', $shown[0]);
        $this->assertSame("From 2 pm, \"sharp\" 😀 see you", end($shown));
        $this->assertNull($chat->draft($json('Check-in starts at 9 am.'), $sources), 'A made-up quote must never be shown.');
        // The answer before its quotes: nothing can be checked yet.
        $this->assertNull($chat->draft('{"answered":true,"kind":"answer","answer":"From 2 pm', $sources));
        $this->assertNull($chat->draft('{"answered":false,"kind":"unknown","citations":[],"answer":"I think', $sources));
    }

    public function test_a_long_text_is_split_without_losing_words(): void
    {
        $body = implode("\n", array_map(fn (int $i): string => "Line {$i} ".str_repeat('word ', 30), range(1, 60)));
        $parts = KnowledgeMatch::split($body);
        $this->assertGreaterThan(5, count($parts));
        $this->assertSame(preg_split('/\s+/', trim($body)), preg_split('/\s+/', trim(implode("\n", $parts))));
    }
}
