<?php

declare(strict_types=1);

namespace WhiteLabel;

/**
 * Our own texts in another language: one JSON file per language in languages/, keyed by the English text, the format of
 * YOOtheme's own files. A text or a file that is missing or damaged stays English. Nothing here is escaped: that is up to
 * the caller.
 */
final class Texts
{
    /** @var array<string, string> */
    private readonly array $strings;

    /** @param string $locale `pt_BR` (WordPress) or `pt-BR` (Joomla) */
    public function __construct(string $locale)
    {
        $file = self::file($locale);
        $data = $file === null ? null : json_decode((string) file_get_contents($file), true);
        $strings = [];
        foreach (is_array($data) ? $data : [] as $english => $text) {
            if (is_string($text)) {
                $strings[(string) $english] = $text;
            }
        }
        $this->strings = $strings;
    }

    /** The exact language, else another region of it (es_MX uses es_ES), else null: English. */
    public static function file(string $locale): ?string
    {
        if (preg_match('/^([a-z]{2,3})(?:[_-][A-Za-z]+)*$/D', $locale, $match) !== 1) {
            return null;
        }

        $folder = dirname(__DIR__) . '/languages/';
        $exact = $folder . str_replace('-', '_', $locale) . '.json';

        return is_file($exact) ? $exact : (glob("{$folder}{$match[1]}_*.json") ?: [null])[0];
    }

    /** $values fill the placeholders (sprintf) after the translation. */
    public function get(string $english, string|int ...$values): string
    {
        $text = $this->strings[$english] ?? $english;

        return $values === [] ? $text : sprintf($text, ...$values);
    }
}
