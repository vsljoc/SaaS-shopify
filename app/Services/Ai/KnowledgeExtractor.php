<?php

declare(strict_types=1);

namespace App\Services\Ai;

use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

class KnowledgeExtractor
{
    public function __construct(private OkfDocument $okf) {}

    public function extract(string $format, string $bytes): array
    {
        if ($format === 'pdf') {
            $process = new Process([PHP_BINARY, '-d', 'memory_limit=128M', '-d', 'display_errors=0', '-d', 'log_errors=0', '-d', 'allow_url_fopen=0', base_path('scripts/extract-knowledge-pdf.php')], base_path(), ['APP_KEY' => false, 'OPENAI_API_KEY' => false, 'ANTHROPIC_API_KEY' => false]);
            $process->setInput($bytes);
            $process->setTimeout(15);
            try {
                $process->run();
            } catch (ProcessTimedOutException) {
                throw ValidationException::withMessages(['file' => 'PDF extraction timed out. Upload a smaller text-based PDF.']);
            }
            if (! $process->isSuccessful()) {
                throw ValidationException::withMessages(['file' => 'This PDF could not be extracted. Use an unprotected text-based PDF up to 100 pages, or paste its text. Scanned images require OCR and are not supported yet.']);
            }
            $bytes = $process->getOutput();
        }

        return $this->okf->extract($bytes);
    }
}
