<?php

declare(strict_types=1);

namespace WhiteLabel;

/** Resets protected keys in a theme config save to their stored values. */
final class SaveGuard
{
    /**
     * @param array<mixed> $values config posted to the save endpoint
     * @param array<mixed> $stored config as stored before the save
     * @param list<string> $keys protected keys; a dot separates nested levels (`a.b`)
     * @return array{values: array<mixed>, reset: list<string>} reset = stored keys the request tried to
     *         change. Keys that were never stored are dropped silently: the customizer posts the whole
     *         config, defaults included, so their presence says nothing about intent.
     */
    public static function apply(array $values, array $stored, array $keys = ProtectedKeys::CONFIG_KEYS): array
    {
        $reset = [];

        foreach ($keys as $key) {
            $path = explode('.', $key);
            [$had, $old] = self::get($stored, $path);
            [$posted, $new] = self::get($values, $path);

            if ($had && $posted && $new !== $old) {
                $reset[] = $key;
            }

            // YOOtheme's Arr::get reads a literal top-level "a.b" before walking the path: drop it.
            if (count($path) > 1) {
                unset($values[$key]);
            }
            $values = $had ? self::set($values, $path, $old) : self::remove($values, $path);
        }

        return ['values' => $values, 'reset' => $reset];
    }

    /**
     * YOOtheme rewrites a config that names an older version, or none, as if it came from that version: protected keys
     * then change after this guard has run (`webp` is dropped, for example).
     *
     * @param array<mixed> $values
     * @param array<mixed> $stored
     */
    public static function outdated(array $values, array $stored): bool
    {
        $old = $stored['version'] ?? null;
        $new = $values['version'] ?? null;

        return is_string($old) && (!is_string($new) || version_compare($new, $old, '<'));
    }

    /**
     * The params of a Joomla template style, which hold the config as a JSON string in `config`. Without a readable config
     * YOOtheme starts from its defaults, so the protected keys are put back then too: a client could clear them otherwise.
     *
     * @param array<mixed> $stored
     * @param list<string> $keys
     * @return array{params: string, reset: list<string>}|null null = nothing to guard
     */
    public static function style(string $json, array $stored, array $keys): ?array
    {
        $params = json_decode($json, true);
        $params = is_array($params) ? $params : [];
        $posted = is_string($params['config'] ?? null) ? json_decode($params['config'], true) : null;
        $result = self::apply(is_array($posted) ? $posted : [], $stored, $keys);
        if (self::outdated($result['values'], $stored)) {
            $result['values']['version'] = $stored['version'];
        }

        if (!is_array($posted)) {
            if ($result['values'] === [] && !isset($params['config'])) {
                return null;
            }
            $result['reset'] = array_values(array_filter($keys, static fn(string $key): bool => self::get($stored, explode('.', $key))[0]));
        }

        $flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR;
        $params['config'] = json_encode($result['values'], $flags);

        return ['params' => json_encode($params, $flags), 'reset' => $result['reset']];
    }

    /**
     * @param array<mixed> $node
     * @param list<string> $path
     * @return array{bool, mixed}
     */
    private static function get(array $node, array $path): array
    {
        foreach ($path as $part) {
            if (!is_array($node) || !array_key_exists($part, $node)) {
                return [false, null];
            }
            $node = $node[$part];
        }

        return [true, $node];
    }

    /**
     * @param array<mixed> $node
     * @param list<string> $path
     * @return array<mixed>
     */
    private static function set(array $node, array $path, mixed $value): array
    {
        $part = array_shift($path);
        if ($part === null) {
            return $node;
        }
        $child = $node[$part] ?? [];
        $node[$part] = $path === [] ? $value : self::set(is_array($child) ? $child : [], $path, $value);

        return $node;
    }

    /**
     * @param array<mixed> $node
     * @param list<string> $path
     * @return array<mixed>
     */
    private static function remove(array $node, array $path): array
    {
        $part = array_shift($path);
        if ($part === null || !array_key_exists($part, $node)) {
            return $node;
        }
        if ($path === []) {
            unset($node[$part]);
        } elseif (is_array($node[$part])) {
            $node[$part] = self::remove($node[$part], $path);
        }

        return $node;
    }
}
