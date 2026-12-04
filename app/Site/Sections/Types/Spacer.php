<?php

declare(strict_types=1);

namespace App\Site\Sections\Types;

use App\Site\Sections\Field;
use App\Site\Sections\SectionType;

final class Spacer extends SectionType
{
    public function key(): string { return 'spacer'; }

    public function name(): string { return 'Space'; }

    public function group(): string { return 'layout'; }

    public function description(): string { return 'Extra room between two sections, with an optional line.'; }

    public function fields(): array
    {
        return [
            Field::select('size', 'Size', ['small' => 'Small', 'medium' => 'Medium', 'large' => 'Large'], 'medium'),
            Field::toggle('divider', 'Draw a line', false),
        ];
    }
}
