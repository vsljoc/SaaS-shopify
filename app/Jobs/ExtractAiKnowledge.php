<?php

namespace App\Jobs;

use App\Services\Ai\KnowledgeService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ExtractAiKnowledge implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 45;

    public function __construct(public string $versionId) {}

    public function handle(KnowledgeService $knowledge): void
    {
        $knowledge->process($this->versionId);
    }
}
