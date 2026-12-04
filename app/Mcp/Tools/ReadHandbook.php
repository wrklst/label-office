<?php

namespace App\Mcp\Tools;

use App\Services\Handbook\Handbook;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('handbook')]
#[Description('Read the handbook of the application: how its records hang together and what its actions do, such as how a period is closed or how a contract splits income. Without a chapter it lists the chapters; with one it answers with that chapter.')]
#[IsReadOnly]
class ReadHandbook extends Tool
{
    public function handle(Request $request, Handbook $handbook): Response
    {
        $slug = (string) $request->get('chapter', '');

        if ($slug === '') {
            return Response::text($handbook->articles()->map(fn (array $article): string => "{$article['slug']}: {$article['title']} ({$article['chapter']})")->implode("\n"));
        }

        $article = $handbook->find($slug);

        return $article === null
            ? Response::error("There is no chapter \"{$slug}\". Call the tool without a chapter to list them.")
            : Response::text("# {$article['title']}\n\n{$article['body']}");
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'chapter' => $schema->string()->description('The name of a chapter as the list gives it, such as "32-periods-statements-and-payouts". Leave out to list the chapters.'),
        ];
    }
}
