<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Templates;

use App\Mcp\Tools\AccountTool;
use App\Services\Mcp\PictureDownload;
use App\Services\UserTemplateService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;

#[IsOpenWorld]
final class AddMyTemplatePicture extends AccountTool
{
    protected const SCOPES = ['templates:write'];

    protected string $name = 'add_my_template_picture';

    protected string $title = 'Add a picture to a template';

    protected string $description = 'Copies a JPG, PNG or WebP picture from a public https address into one of the person\'s own templates and returns the value to use in a picture setting. Only use pictures the person may use.';

    public function __construct(private readonly PictureDownload $download, private readonly UserTemplateService $templates) {}

    public function schema(JsonSchema $schema): array
    {
        return [
            'my_template_id' => $schema->string()->description('Id from list_my_templates.')->required(),
            'url' => $schema->string()->description('https:// address of the picture itself, up to 10 MB.')->required(),
            'alt' => $schema->string()->description('What the picture shows, for people who cannot see it. Up to 200 characters.')->required(),
        ];
    }

    protected function rules(): array
    {
        return ['my_template_id' => ['required', 'uuid'], 'url' => ['required', 'string', 'max:500'], 'alt' => ['required', 'string', 'max:200']];
    }

    protected function run(array $input): array
    {
        $user = $this->session()->user;
        $this->templates->find($user, $input['my_template_id']);
        $file = $this->download->get($user, $input['url']);

        return ['picture' => $this->templates->addPicture($user, $input['my_template_id'], $file['raw'], $file['name'], trim($input['alt']))];
    }
}
