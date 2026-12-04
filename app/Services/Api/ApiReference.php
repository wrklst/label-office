<?php

namespace App\Services\Api;

use App\Enums\ApiAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Routing\Route;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route as Router;
use Illuminate\Support\Str;
use ReflectionException;
use ReflectionMethod;
use ReflectionNamedType;

/**
 * What the API offers, read from the routes and the code behind them, so
 * the list cannot fall behind the application: each endpoint with the
 * access it needs, what its action says about itself, and the fields its
 * form checks. The reference in the handbook and the MCP server both
 * read it from here.
 *
 * @phpstan-type Endpoint array{method: string, path: string, access: string, summary: string, fields: list<array{name: string, rules: string}>}
 */
class ApiReference
{
    /** What an action of a resource does when it does not say so itself. */
    private const array SUMMARIES = [
        'index' => 'The list of :things, as its page shows it.',
        'show' => 'One :thing, as its page shows it.',
        'create' => 'What the form to add a :thing offers.',
        'edit' => 'What the form to change a :thing offers.',
        'store' => 'Add a :thing.',
        'update' => 'Change a :thing.',
        'destroy' => 'Delete a :thing.',
    ];

    /** The rules worth telling whoever sends a field. */
    private const array RULES = [
        'required', 'required_if', 'required_with', 'required_without', 'nullable', 'accepted',
        'string', 'integer', 'numeric', 'decimal', 'boolean', 'array', 'date', 'date_format', 'email', 'url', 'uuid', 'file', 'image',
        'min', 'max', 'size', 'between', 'digits', 'alpha', 'distinct', 'different', 'mimes', 'mimetypes',
        'before', 'before_or_equal', 'after', 'after_or_equal',
    ];

    /**
     * @return Collection<int, Endpoint>
     */
    public static function endpoints(): Collection
    {
        return once(fn (): Collection => collect(Router::getRoutes()->getRoutes())
            ->filter(fn (Route $route): bool => Str::startsWith((string) $route->getName(), 'api.'))
            ->map(fn (Route $route): array => [
                'method' => (string) collect($route->methods())->first(fn (string $method): bool => $method !== 'HEAD'),
                'path' => '/'.ltrim(Str::after($route->uri(), 'api/v1'), '/'),
                'access' => self::access($route),
                'summary' => self::summary($route),
                'fields' => self::fields($route),
            ])
            ->sortBy(fn (array $endpoint): array => [
                ! Str::startsWith($endpoint['path'], '/website'),
                Str::before(ltrim($endpoint['path'], '/'), '/'),
                $endpoint['path'],
                array_search($endpoint['method'], ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], true),
            ])
            ->values());
    }

    /**
     * The endpoints that have every given word in their address, method or summary.
     *
     * @return Collection<int, Endpoint>
     */
    public static function search(string $words): Collection
    {
        $words = array_filter(explode(' ', Str::lower($words)));

        return self::endpoints()
            ->filter(fn (array $endpoint): bool => Str::containsAll(Str::lower("{$endpoint['method']} {$endpoint['path']} {$endpoint['summary']}"), $words))
            ->values();
    }

    /**
     * One endpoint as a line of text, with its fields below it.
     *
     * @param  Endpoint  $endpoint
     */
    public static function line(array $endpoint): string
    {
        $fields = array_map(fn (array $field): string => "    {$field['name']}".($field['rules'] === '' ? '' : ": {$field['rules']}"), $endpoint['fields']);

        return implode("\n", ["{$endpoint['method']} {$endpoint['path']} [{$endpoint['access']}] {$endpoint['summary']}", ...$fields]);
    }

    /**
     * The reference as the handbook article docs/54-api-reference.md.
     */
    public static function markdown(): string
    {
        $sections = self::endpoints()
            ->groupBy(fn (array $endpoint): string => Str::before(ltrim($endpoint['path'], '/'), '/'))
            ->map(function (Collection $endpoints, string $area): string {
                $rows = $endpoints->map(function (array $endpoint): string {
                    $fields = collect($endpoint['fields'])
                        ->map(fn (array $field): string => "`{$field['name']}`".($field['rules'] === '' ? '' : ' ('.str_replace('|', '\\|', $field['rules']).')'))
                        ->implode(', ');

                    return "| `{$endpoint['method']}` | `{$endpoint['path']}` | {$endpoint['access']} | ".str_replace('|', '\\|', $endpoint['summary']).($fields === '' ? '' : " Fields: {$fields}.").' |';
                })->implode("\n");

                return '## '.Str::headline($area)."\n\n| Method | Address | Token | What it does |\n| --- | --- | --- | --- |\n{$rows}";
            })
            ->implode("\n\n");

        return <<<MARKDOWN
        # API reference

        Every endpoint of the API, read from the application itself by `php artisan royalties:api-reference`. How to sign in, what the answers look like and how a website or an AI assistant uses the API is in [API and MCP server](53-api-and-mcp.md).

        Addresses are relative to `/api/v1`. **Token** is the least access a token needs: *Website*, *Read* or *Read and change*; a *signed address* needs no token and is handed out by another endpoint. Fields are listed as the form of the app checks them; what a field means is in the chapter about the record. A request that leaves out or mistypes a field is answered with status 422 and what is wrong with each field.

        {$sections}

        MARKDOWN;
    }

    private static function access(Route $route): string
    {
        $scope = collect($route->gatherMiddleware())->first(fn (mixed $middleware): bool => is_string($middleware) && Str::startsWith($middleware, 'scope:'));

        return $scope === null
            ? 'Signed address'
            : ApiAccess::from(Str::between($scope, 'scope:', ','))->label();
    }

    /**
     * What the action says about itself: the first paragraph of its doc
     * block, or for the plain actions of a resource what they always do.
     */
    private static function summary(Route $route): string
    {
        $method = self::action($route);
        $comment = $method?->getDocComment();

        if (is_string($comment)) {
            $text = collect(preg_split('/\R/', $comment) ?: [])
                ->map(fn (string $line): string => trim((string) preg_replace('#^\s*/?\*+/?\s?#', '', $line)))
                ->skipWhile(fn (string $line): bool => $line === '')
                ->takeWhile(fn (string $line): bool => $line !== '' && ! Str::startsWith($line, '@'))
                ->implode(' ');

            if ($text !== '') {
                return $text;
            }
        }

        $thing = Str::lower(Str::headline(Str::beforeLast(class_basename((string) $route->getControllerClass()), 'Controller')));
        $name = $method?->getName() ?? '';

        return isset(self::SUMMARIES[$name])
            ? str_replace([':things', 'a :thing', ':thing'], [Str::plural($thing), (preg_match('/^[aeiou]/', $thing) ? 'an ' : 'a ').$thing, $thing], self::SUMMARIES[$name])
            : Str::ucfirst(Str::lower(Str::headline($name))).' ('.Str::plural($thing).').';
    }

    /**
     * The fields the action checks, read from the rules of its form
     * request or from the rules it checks itself. Read from the code as
     * text and not run, since rules ask for a label and a record.
     *
     * @return list<array{name: string, rules: string}>
     */
    private static function fields(Route $route): array
    {
        $method = self::action($route);

        if ($method === null) {
            return [];
        }

        foreach ($method->getParameters() as $parameter) {
            $type = $parameter->getType();

            if ($type instanceof ReflectionNamedType && is_subclass_of($type->getName(), FormRequest::class) && method_exists($type->getName(), 'rules')) {
                return self::rulesIn(self::source(new ReflectionMethod($type->getName(), 'rules')));
            }
        }

        return preg_match_all('/validate\(\[(.*?)\]\)/s', self::source($method), $matches) > 0
            ? self::rulesIn(implode("\n", $matches[1]))
            : [];
    }

    /**
     * The fields named in a piece of code that holds rules, each with the
     * rules that say something to whoever sends it: whether it is needed,
     * its kind, its limits and the values it takes.
     *
     * @return list<array{name: string, rules: string}>
     */
    private static function rulesIn(string $code): array
    {
        preg_match_all('/^\s*\'([\w.*-]+)\'\s*=>\s*(.+)$/m', $code, $matches, PREG_SET_ORDER);

        $fields = array_map(function (array $match): array {
            $rules = [];
            $line = (string) preg_replace_callback('/Rule::enum\((\w+)::class\)|Rule::in\(\[(.*?)\]\)|inLabel\(\'(\w+)\'\)/', function (array $rule) use (&$rules): string {
                $enum = 'App\\Enums\\'.$rule[1];

                $rules[] = match (true) {
                    ($rule[3] ?? '') !== '' => 'id of one of the '.str_replace('_', ' ', $rule[3]),
                    ($rule[2] ?? '') !== '' => 'one of '.implode(', ', array_map(fn (string $value): string => trim($value, " '\""), explode(',', $rule[2]))),
                    enum_exists($enum) => 'one of '.implode(', ', array_map(fn (object $case): string => (string) ($case->value ?? $case->name), $enum::cases())),
                    default => 'one of a fixed list',
                };

                return '';
            }, $match[2]);

            preg_match_all('/\'([a-z_]+)(:[\w,.\/-]+)?\'/', $line, $plain, PREG_SET_ORDER);

            return ['name' => $match[1], 'rules' => implode(', ', [
                ...array_map(fn (array $rule): string => $rule[0] === '' ? '' : trim($rule[0], "'"), array_filter($plain, fn (array $rule): bool => in_array($rule[1], self::RULES, true))),
                ...$rules,
            ])];
        }, $matches);

        // A message for a rule, as in "file.max", is no field.
        return array_values(array_filter($fields, fn (array $field): bool => $field['rules'] !== '' || ! in_array(Str::afterLast($field['name'], '.'), self::RULES, true)));
    }

    private static function source(ReflectionMethod $method): string
    {
        $lines = file((string) $method->getFileName()) ?: [];

        return implode('', array_slice($lines, $method->getStartLine() - 1, $method->getEndLine() - $method->getStartLine() + 1));
    }

    private static function action(Route $route): ?ReflectionMethod
    {
        try {
            return $route->getControllerClass() === null ? null : new ReflectionMethod($route->getControllerClass(), $route->getActionMethod());
        } catch (ReflectionException) {
            return null;
        }
    }
}
