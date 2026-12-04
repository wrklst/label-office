<?php

namespace App\Enums;

/**
 * How much of a label a token made under Settings → API tokens opens.
 * Each level includes the ones before it. The values are the scopes of
 * the token, as Laravel Passport checks them.
 */
enum ApiAccess: string
{
    /** What a website shows: the releases that are out, their artists, tracks and links. */
    case Website = 'website';

    /** Everything an admin of the label sees. */
    case Read = 'read';

    /** Everything an admin of the label sees and changes. */
    case Write = 'write';

    /**
     * The scope of an app a person connected through OAuth, as the MCP
     * package names it. Such an app acts as that person: it reads and
     * changes what they can.
     */
    public const string CONNECTED_APP = 'mcp:use';

    public function label(): string
    {
        return match ($this) {
            self::Website => 'Website',
            self::Read => 'Read',
            self::Write => 'Read and change',
        };
    }

    /**
     * What the level opens, as the token page and the consent page say it.
     */
    public function description(): string
    {
        return match ($this) {
            self::Website => 'Read what a website shows: releases that are out, their artists, tracks and links.',
            self::Read => 'Read everything an admin of the label sees.',
            self::Write => 'Read and change everything an admin of the label can.',
        };
    }

    /**
     * The scopes a token of this level carries: its own and those of the levels before it.
     *
     * @return list<string>
     */
    public function scopes(): array
    {
        return array_map(
            fn (self $level): string => $level->value,
            array_slice(self::cases(), 0, array_search($this, self::cases(), true) + 1),
        );
    }

    /**
     * The scopes that open a route of this level, for the "scope" middleware:
     * the level itself, and a connected app.
     */
    public function middleware(): string
    {
        return "scope:{$this->value},".self::CONNECTED_APP;
    }

    /**
     * The highest level a list of scopes amounts to, if any.
     *
     * @param  list<string>  $scopes
     */
    public static function of(array $scopes): ?self
    {
        if (in_array(self::CONNECTED_APP, $scopes, true)) {
            return self::Write;
        }

        return collect(self::cases())->last(fn (self $level): bool => in_array($level->value, $scopes, true));
    }
}
