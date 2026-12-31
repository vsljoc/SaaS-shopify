<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Sites;

use App\Mcp\Tools\AccountTool;
use App\Services\SiteMediaService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
final class ListPictures extends AccountTool
{
    protected const SCOPES = ['sites:read'];

    protected const SWITCH = 'design';

    protected string $name = 'list_pictures';

    protected string $title = 'Pictures of a site';

    protected string $description = 'The pictures in a site\'s library, newest first, 40 at a time. Use the id as the value of a picture setting.';

    public function __construct(private readonly SiteMediaService $media) {}

    public function schema(JsonSchema $schema): array
    {
        return [
            'site_id' => $schema->string()->description('Site id from list_sites.')->required(),
            'page' => $schema->integer()->description('1 for the newest; "next" in the answer is the page after it.'),
        ];
    }

    protected function rules(): array
    {
        return ['site_id' => ['required', 'string'], 'page' => ['sometimes', 'integer', 'min:1', 'max:10000']];
    }

    protected function run(array $input): array
    {
        $list = $this->media->list($this->session()->user, $this->site($input), (int) ($input['page'] ?? 1));

        return ['pictures' => array_map(static fn (array $p): array => array_diff_key($p, ['thumb' => 1, 'bytes' => 1]), $list['data']), 'next' => $list['next']];
    }
}
