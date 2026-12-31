<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Sites;

use App\Mcp\Tools\AccountTool;
use App\Services\Mcp\PictureDownload;
use App\Services\SiteMediaService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;

#[IsOpenWorld]
final class AddPicture extends AccountTool
{
    protected const SCOPES = ['sites:write'];

    protected const SWITCH = 'design';

    protected string $name = 'add_picture';

    protected string $title = 'Add a picture';

    protected string $description = 'Copies a JPG, PNG or WebP picture from a public https address into a site\'s library and returns its id. Only use pictures the person may use on their site.';

    public function __construct(private readonly PictureDownload $download, private readonly SiteMediaService $media) {}

    public function schema(JsonSchema $schema): array
    {
        return [
            'site_id' => $schema->string()->description('Site id from list_sites.')->required(),
            'url' => $schema->string()->description('https:// address of the picture itself, up to 10 MB.')->required(),
            'alt' => $schema->string()->description('What the picture shows, for people who cannot see it. Up to 200 characters.')->required(),
        ];
    }

    protected function rules(): array
    {
        return ['site_id' => ['required', 'string'], 'url' => ['required', 'string', 'max:500'], 'alt' => ['required', 'string', 'max:200']];
    }

    protected function run(array $input): array
    {
        $user = $this->session()->user;
        $site = $this->site($input);
        $file = $this->download->get($user, $input['url']);

        return ['picture' => array_diff_key($this->media->store($user, $site, $file['raw'], $file['name'], trim($input['alt'])), ['thumb' => 1, 'bytes' => 1])];
    }
}
