<?php

namespace App\Enums;

/**
 * What kind of site a domain is, as far as airplay goes. Only radio and
 * mix sites can show that a track was played.
 */
enum AirplaySiteCategory: string
{
    case Radio = 'radio';
    case Mixes = 'mixes';
    case Shop = 'shop';
    case Own = 'own';
    case Other = 'other';

    /**
     * Whether findings on such a site are listed for review.
     */
    public function isListed(): bool
    {
        return $this === self::Radio || $this === self::Mixes;
    }

    public function label(): string
    {
        return match ($this) {
            self::Radio => __('Radio'),
            self::Mixes => __('DJ sets and mixes'),
            self::Shop => __('Shop or streaming service'),
            self::Own => __('Label or artist website'),
            self::Other => __('Something else'),
        };
    }
}
