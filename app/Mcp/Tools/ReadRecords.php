<?php

namespace App\Mcp\Tools;

use App\Services\Api\ApiCall;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('read')]
#[Description('Read from the label: a GET request to the API. The answer is what the page of the application shows, as JSON. A list is paged ("page") and narrowed with the query the page itself uses, most often "search". To get parts of a large page, name them in the query as "only", separated by commas.')]
#[IsReadOnly]
class ReadRecords extends Tool
{
    /** How long an answer may be before it is asked for in parts. */
    private const int LIMIT = 100_000;

    public function handle(Request $request, ApiCall $api): Response
    {
        ['status' => $status, 'body' => $body] = $api->send(request(), 'GET', (string) $request->get('path'), (array) $request->get('query', []));

        if ($status >= 400) {
            return Response::error("The API answered {$status}: ".(is_array($body) ? ($body['message'] ?? json_encode($body)) : $body));
        }

        $text = is_string($body) ? $body : (string) json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        if (strlen($text) > self::LIMIT && is_array($body)) {
            $parts = collect($body)->map(fn (mixed $part, string|int $name): string => "{$name} (".strlen((string) json_encode($part)).' characters)')->implode(', ');

            return Response::error('The answer has '.strlen($text)." characters, too many to pass on at once. Ask for the parts you need with the query \"only\", for example {\"only\": \"name,other\"}. Its parts: {$parts}.");
        }

        return Response::text($text);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'path' => $schema->string()->description('The address below /api/v1, as find_endpoints lists it with the numbers filled in: "releases", "releases/12", "periods/3/payees/7".')->required(),
            'query' => $schema->object()->description('The query of the request, such as {"search": "example", "page": 2}.'),
        ];
    }
}
