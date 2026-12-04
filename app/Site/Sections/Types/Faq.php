<?php

declare(strict_types=1);

namespace App\Site\Sections\Types;

use App\Site\Sections\Field;
use App\Site\Sections\SectionType;

final class Faq extends SectionType
{
    public function key(): string { return 'faq'; }

    public function name(): string { return 'Questions and answers'; }

    public function group(): string { return 'text'; }

    public function description(): string { return 'Questions that open to show their answer.'; }

    public function fields(): array
    {
        return [
            Field::text('heading', 'Heading', 120),
            Field::textarea('text', 'Text under the heading', 300),
            Field::select('layout', 'Layout', ['beside' => 'Heading beside the questions', 'stacked' => 'Heading above the questions']),
            Field::color('background', 'Background'),
            Field::text('anchor', 'Section link name (optional)', 40),
        ];
    }

    public function blocks(): array
    {
        return [
            'question' => [
                'name' => 'Question',
                'max' => 20,
                'fields' => [
                    Field::text('question', 'Question', 200)->required(),
                    Field::textarea('answer', 'Answer', 1200),
                ],
            ],
        ];
    }

    public function defaults(): array
    {
        return ['heading' => 'Questions and answers'];
    }

    public function defaultBlocks(): array
    {
        return [
            ['type' => 'question', 'settings' => ['question' => 'How long does delivery take?', 'answer' => 'Say how soon you send orders and how long they usually take to arrive.']],
            ['type' => 'question', 'settings' => ['question' => 'Can I change or cancel my order?', 'answer' => 'Explain until when changes are possible and how to ask for one.']],
            ['type' => 'question', 'settings' => ['question' => 'How do I reach you?', 'answer' => 'Give your email address and the hours when you reply.']],
        ];
    }
}
