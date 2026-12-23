<?php

declare(strict_types=1);

namespace App\Media\Uploads;

use App\Media\Models\MediaKind;

/**
 * Every type the library can take, with the contents that are accepted for
 * it. Which of them a site allows is a setting, but nothing outside this list.
 */
final class FileTypes
{
    /** OOXML and OpenDocument files are ZIP archives, older libmagic says so. */
    private const array OFFICE_FALLBACK = ['application/zip', 'application/octet-stream'];

    /** @var array<string, array{kind: MediaKind, mimes: list<string>}> */
    private const array ALL = [
        'jpg' => ['kind' => MediaKind::Image, 'mimes' => ['image/jpeg']],
        'png' => ['kind' => MediaKind::Image, 'mimes' => ['image/png']],
        'gif' => ['kind' => MediaKind::Image, 'mimes' => ['image/gif']],
        'webp' => ['kind' => MediaKind::Image, 'mimes' => ['image/webp']],
        'avif' => ['kind' => MediaKind::Image, 'mimes' => ['image/avif']],
        'svg' => ['kind' => MediaKind::Image, 'mimes' => ['image/svg+xml', 'image/svg', 'text/xml', 'application/xml', 'text/plain', 'text/html']],
        'pdf' => ['kind' => MediaKind::Document, 'mimes' => ['application/pdf']],
        'doc' => ['kind' => MediaKind::Document, 'mimes' => ['application/msword', 'application/vnd.ms-office', 'application/CDFV2', 'application/x-ole-storage']],
        'docx' => ['kind' => MediaKind::Document, 'mimes' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', ...self::OFFICE_FALLBACK]],
        'xls' => ['kind' => MediaKind::Document, 'mimes' => ['application/vnd.ms-excel', 'application/vnd.ms-office', 'application/CDFV2', 'application/x-ole-storage']],
        'xlsx' => ['kind' => MediaKind::Document, 'mimes' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', ...self::OFFICE_FALLBACK]],
        'pptx' => ['kind' => MediaKind::Document, 'mimes' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', ...self::OFFICE_FALLBACK]],
        'odt' => ['kind' => MediaKind::Document, 'mimes' => ['application/vnd.oasis.opendocument.text', ...self::OFFICE_FALLBACK]],
        'ods' => ['kind' => MediaKind::Document, 'mimes' => ['application/vnd.oasis.opendocument.spreadsheet', ...self::OFFICE_FALLBACK]],
        'txt' => ['kind' => MediaKind::Document, 'mimes' => ['text/plain']],
        // Captions of a video (WebVTT): plain text, shown by the browser's own player.
        'vtt' => ['kind' => MediaKind::Document, 'mimes' => ['text/vtt', 'text/plain']],
        'csv' => ['kind' => MediaKind::Document, 'mimes' => ['text/csv', 'text/plain', 'application/csv']],
        'zip' => ['kind' => MediaKind::Document, 'mimes' => ['application/zip']],
        'mp4' => ['kind' => MediaKind::Video, 'mimes' => ['video/mp4']],
        'webm' => ['kind' => MediaKind::Video, 'mimes' => ['video/webm']],
        'mov' => ['kind' => MediaKind::Video, 'mimes' => ['video/quicktime']],
        'mp3' => ['kind' => MediaKind::Audio, 'mimes' => ['audio/mpeg', 'audio/mp3']],
        'm4a' => ['kind' => MediaKind::Audio, 'mimes' => ['audio/mp4', 'audio/x-m4a', 'video/mp4']],
        'ogg' => ['kind' => MediaKind::Audio, 'mimes' => ['audio/ogg', 'application/ogg']],
        'wav' => ['kind' => MediaKind::Audio, 'mimes' => ['audio/wav', 'audio/x-wav', 'audio/vnd.wave']],
        'woff2' => ['kind' => MediaKind::Font, 'mimes' => ['font/woff2', 'application/font-woff2']],
    ];

    /** Only for developers: SVG can hold scripts, fonts belong to the design system. */
    public const array DEVELOPER_ONLY = ['svg', 'woff2'];

    /** Other spellings of the same type. */
    private const array ALIASES = ['jpeg' => 'jpg', 'jpe' => 'jpg'];

    /** Allowed on a new site. ZIP is not, because nobody can see what is inside. */
    public const array DEFAULT_ALLOWED = [
        'jpg', 'png', 'gif', 'webp', 'avif', 'svg', 'pdf', 'doc', 'docx', 'xls', 'xlsx', 'pptx', 'odt', 'ods', 'txt', 'csv', 'vtt', 'mp4', 'webm', 'mp3', 'm4a', 'ogg', 'wav', 'woff2',
    ];

    /** @return list<string> */
    public static function extensions(): array
    {
        return array_keys(self::ALL);
    }

    /** The canonical extension of a file name, or null for an unknown type. */
    public static function extensionOf(string $filename): ?string
    {
        $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        $extension = self::ALIASES[$extension] ?? $extension;

        return isset(self::ALL[$extension]) ? $extension : null;
    }

    public static function kind(string $extension): MediaKind
    {
        return self::ALL[$extension]['kind'];
    }

    /** @return list<string> */
    public static function mimes(string $extension): array
    {
        return self::ALL[$extension]['mimes'] ?? [];
    }

    /** The type that the browser and the server are told about. */
    public static function mime(string $extension): string
    {
        return self::ALL[$extension]['mimes'][0];
    }

    /** Images that we resize. SVG scales by itself, GIF may be animated. */
    public static function isResizable(string $extension): bool
    {
        return in_array($extension, ['jpg', 'png', 'webp', 'avif'], true);
    }
}
