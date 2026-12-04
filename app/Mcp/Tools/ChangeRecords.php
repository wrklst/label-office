<?php

namespace App\Mcp\Tools;

use App\Enums\ApiAccess;
use App\Models\User;
use App\Services\Api\ApiCall;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Http\Request as HttpRequest;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Name('change')]
#[Description('Change the label: a POST, PUT, PATCH or DELETE request to the API. It does what the same button or form of the application does, at once and for real; deleting cannot be undone. Take the address and the fields from find_endpoints. The answer has the message of the application, what was created and where the result is read; a refusal says which field is wrong and why.')]
#[IsDestructive]
class ChangeRecords extends Tool
{
    /**
     * Offered only to whoever may change something. The API refuses a
     * change from anyone else whatever this says: not listing the tool
     * spares an assistant that only reads the attempt.
     */
    public function shouldRegister(HttpRequest $request): bool
    {
        $user = $request->user();
        $token = $user instanceof User ? $user->currentAccessToken() : null;

        return $token !== null && ($token->can(ApiAccess::Write->value) || $token->can(ApiAccess::CONNECTED_APP));
    }

    public function handle(Request $request, ApiCall $api): Response
    {
        $validated = $request->validate([
            'method' => ['required', 'string', 'in:POST,PUT,PATCH,DELETE'],
            'path' => ['required', 'string'],
            'data' => ['nullable', 'array'],
        ]);

        ['status' => $status, 'body' => $body] = $api->send(request(), $validated['method'], $validated['path'], data: $validated['data'] ?? []);
        $text = is_string($body) ? $body : (string) json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return $status >= 400
            ? Response::error("The API answered {$status}: {$text}")
            : Response::text($text === '[]' ? 'Done.' : $text);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'method' => $schema->string()->enum(['POST', 'PUT', 'PATCH', 'DELETE'])->description('As find_endpoints lists it for the address.')->required(),
            'path' => $schema->string()->description('The address below /api/v1, with the numbers filled in: "artists", "releases/12", "periods/3/publish".')->required(),
            'data' => $schema->object()->description('The fields of the request, named as find_endpoints lists them. A change of a record takes all its required fields, not only the ones that differ.'),
        ];
    }
}
