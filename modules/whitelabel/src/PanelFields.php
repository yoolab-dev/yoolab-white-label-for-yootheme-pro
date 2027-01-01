<?php

declare(strict_types=1);

namespace WhiteLabel;

/**
 * Derives what a client must not reach from the live customizer config, so fields that other
 * extensions add to a hidden panel (e.g. YOOedge Images' `edge_images` in Advanced) are covered too.
 */
final class PanelFields
{
    /** Field types that hold no theme config value. */
    private const NO_VALUE = ['description', 'cache', 'config', 'button-panel'];

    /**
     * Hidden panels: `ProtectedKeys::PANELS` plus every sub-panel opened from one of them through a
     * `button-panel` field (Advanced → Image Quality), followed transitively.
     *
     * @param array<mixed> $customizer value of config `customizer`, or YOOtheme's `customizer.php`
     * @return list<string>
     */
    public static function hiddenPanels(array $customizer): array
    {
        $panels = is_array($customizer['panels'] ?? null) ? $customizer['panels'] : [];
        $hidden = ProtectedKeys::PANELS;

        for ($i = 0; $i < count($hidden); $i++) {
            foreach (self::fields($panels, $hidden[$i]) as [, $field]) {
                $target = $field['panel'] ?? null;
                if (($field['type'] ?? null) === 'button-panel' && is_string($target) && !in_array($target, $hidden, true)) {
                    $hidden[] = $target;
                }
            }
        }

        return $hidden;
    }

    /**
     * Theme config keys edited through the hidden panels.
     *
     * @param array<mixed> $customizer
     * @return list<string> sorted, unique
     */
    public static function keys(array $customizer): array
    {
        $panels = is_array($customizer['panels'] ?? null) ? $customizer['panels'] : [];
        $keys = [];

        foreach (self::hiddenPanels($customizer) as $panel) {
            foreach (self::fields($panels, $panel) as [$name, $field]) {
                if (!in_array($field['type'] ?? null, self::NO_VALUE, true) && self::isKey($name)) {
                    $keys[$name] = true;
                }
            }
        }

        $keys = array_keys($keys);
        sort($keys);

        return $keys;
    }

    /** Config key names the guard accepts: YOOtheme style names, dotted paths, no leading `_`. */
    public static function isKey(string $name): bool
    {
        return preg_match('/^[A-Za-z][A-Za-z0-9_\-]*(\.[A-Za-z0-9_\-]+)*$/', $name) === 1;
    }

    /**
     * @param array<mixed> $panels
     * @return list<array{string, array<mixed>}> name and field
     */
    private static function fields(array $panels, string $panel): array
    {
        $panel = $panels[$panel] ?? null;
        $fields = is_array($panel) ? $panel['fields'] ?? null : null;

        return self::flatten(is_array($fields) ? $fields : []);
    }

    /**
     * Fields with their effective name (`name` overrides the array key); containers (`fields`) are expanded. A list, because
     * fields added without a name have a number for a key, and two of them can have the same one.
     *
     * @param array<mixed> $fields
     * @return list<array{string, array<mixed>}> name and field
     */
    private static function flatten(array $fields): array
    {
        $out = [];

        foreach ($fields as $key => $field) {
            if (!is_array($field)) {
                continue;
            }
            if (is_array($field['fields'] ?? null)) {
                $out = [...$out, ...self::flatten($field['fields'])];
                continue;
            }
            $name = $field['name'] ?? $key;
            if (is_string($name) || is_int($name)) {
                $out[] = [(string) $name, $field];
            }
        }

        return $out;
    }
}
