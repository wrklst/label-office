<?php

namespace App\Enums;

enum ArtistFileKind: string
{
    case Photo = 'photo';
    case Banner = 'banner';
    case Logo = 'logo';
    case PressKit = 'press_kit';
    case Rider = 'rider';
    case Document = 'document';
    case Video = 'video';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Photo => 'Press photo',
            self::PressKit => 'Press kit',
            default => ucfirst($this->value),
        };
    }

    /**
     * Pick the kind a freshly uploaded file most likely is.
     */
    public static function guess(?string $mimeType, string $extension): self
    {
        return match (true) {
            str_starts_with((string) $mimeType, 'image/') => self::Photo,
            str_starts_with((string) $mimeType, 'video/') => self::Video,
            in_array(strtolower($extension), ['pdf', 'doc', 'docx', 'txt', 'rtf', 'md', 'odt'], true) => self::Document,
            default => self::Other,
        };
    }
}
