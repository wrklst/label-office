<?php

namespace App\Mcp\Tools;

use App\Services\Api\ApiReference;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('find_endpoints')]
#[Description('List what the API offers: each endpoint with its method, its address, the access it needs, what it does and the fields it takes. Search with one or two words, such as "payout", "release files" or "contract". Use the addresses with the read and change tools.')]
#[IsReadOnly]
class FindEndpoints extends Tool
{
    /** How many endpoints one answer lists. */
    private const int LIMIT = 40;

    public function handle(Request $request): Response
    {
        $search = (string) $request->get('search', '');
        $found = ApiReference::search($search);

        if ($found->isEmpty()) {
            return Response::text("Nothing matches \"{$search}\". Search with a single word of what you look for, such as \"release\", \"payee\", \"period\" or \"import\".");
        }

        return Response::text(implode("\n\n", [
            ...$found->take(self::LIMIT)->map(ApiReference::line(...)),
            ...($found->count() > self::LIMIT ? ['And '.($found->count() - self::LIMIT).' more: search with another word to narrow them.'] : []),
        ]));
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('Words every listed endpoint has in its address or in what it does.')->required(),
        ];
    }
}
