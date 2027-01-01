<?php

declare(strict_types=1);

// The WordPress functions that the settings page and WordpressPlatform call, written by hand after WordPress's public API.
// They stand in the namespace of those classes, where PHP looks first, beside the doubles of UpdatesTest. A test sets the
// site up in $GLOBALS['wp_site']. wp_die() and a redirect end the request: here they throw, so a test sees where it ended.

namespace WhiteLabel\Tests\Support {
    final class RequestEnd extends \Exception {}
}

namespace WhiteLabel\Wordpress {
    use WhiteLabel\Tests\Support\RequestEnd;

    /** The locks of wp-config.php are constants, and a constant stays for the whole run: a test sets them up here instead. */
    function defined(string $name): bool
    {
        return isset($GLOBALS['wp_site']['constants'][$name]);
    }

    function constant(string $name): mixed
    {
        return $GLOBALS['wp_site']['constants'][$name];
    }

    function get_option(string $name, mixed $default = false): mixed
    {
        return $GLOBALS['wp_site']['options'][$name] ?? $default;
    }

    function update_option(string $name, mixed $value, ?bool $autoload = null): bool
    {
        $GLOBALS['wp_site']['options'][$name] = $value;
        $GLOBALS['wp_site']['autoload'][$name] = $autoload;

        return true;
    }

    function current_user_can(string $capability): bool
    {
        $can = $GLOBALS['wp_site']['can'] ?? [];

        return $can instanceof \Throwable ? throw $can : \in_array($capability, $can, true);
    }

    function determine_locale(): string
    {
        return $GLOBALS['wp_site']['locale'] ?? 'en_US';
    }

    function get_current_user_id(): int
    {
        return 42;
    }

    function get_theme_mod(string $name, mixed $default = false): mixed
    {
        return $GLOBALS['wp_site']['mods'][$name] ?? $default;
    }

    function wp_attachment_is_image(int $id): bool
    {
        return isset($GLOBALS['wp_site']['images'][$id]);
    }

    function wp_get_attachment_url(int $id): string|false
    {
        return $GLOBALS['wp_site']['images'][$id] ?? false;
    }

    /** @return array{basedir: string} */
    function wp_upload_dir(?string $time = null, bool $create = true): array
    {
        return ['basedir' => $create ? throw new \LogicException('asks WordPress to create folders') : '/site/uploads/'];
    }

    function wp_die(string $message, int $status = 500): never
    {
        throw new RequestEnd("died: {$message}", $status);
    }

    function check_admin_referer(string $action): int
    {
        return ($GLOBALS['wp_site']['nonce'] ?? '') === $action ? 1 : wp_die('expired', 403);
    }

    function admin_url(string $path): string
    {
        return "/wp-admin/{$path}";
    }

    /** @param array<string, string> $args */
    function add_query_arg(array $args, string $url): string
    {
        return $url . '?' . http_build_query($args);
    }

    function wp_safe_redirect(string $url): never
    {
        throw new RequestEnd("redirect: {$url}", 302);
    }

    function set_transient(string $name, mixed $value, int $seconds): bool
    {
        $GLOBALS['wp_site']['transients'][$name] = $value;

        return true;
    }

    /** WordPress adds a slash before quotes to everything in $_POST. */
    function wp_unslash(mixed $value): mixed
    {
        return is_array($value) ? array_map(wp_unslash(...), $value) : (is_string($value) ? stripslashes($value) : $value);
    }

    function sanitize_text_field(string $text): string
    {
        return trim((string) preg_replace('/[\r\n\t ]+/', ' ', strip_tags($text)));
    }

    function esc_html__(string $text, string $domain): string
    {
        return htmlspecialchars($text, ENT_QUOTES);
    }

    function esc_html(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES, double_encode: false);
    }

    function esc_attr(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES, double_encode: false);
    }

    function esc_attr__(string $text, string $domain): string
    {
        return esc_attr($text);
    }

    function __(string $text, string $domain): string
    {
        return $text;
    }

    function sanitize_key(string $key): string
    {
        return (string) preg_replace('/[^a-z0-9_\-]/', '', strtolower($key));
    }

    function get_transient(string $name): mixed
    {
        return $GLOBALS['wp_site']['transients'][$name] ?? false;
    }

    function delete_transient(string $name): bool
    {
        unset($GLOBALS['wp_site']['transients'][$name]);

        return true;
    }

    function wp_nonce_field(string $action): void
    {
        echo '<input type="hidden" name="_wpnonce" value="' . $action . '">';
    }

    function submit_button(string $text): void
    {
        echo '<input type="submit" id="submit" value="' . esc_attr($text) . '">';
    }

    function checked(mixed $checked, mixed $current, bool $display): string
    {
        return $checked === $current ? " checked='checked'" : '';
    }

    function wp_get_attachment_image_url(int $id, string $size): string|false
    {
        return wp_get_attachment_url($id);
    }

    function get_the_title(int $id): string
    {
        return $GLOBALS['wp_site']['titles'][$id] ?? '';
    }

    function remove_accents(string $text): string
    {
        return $text;
    }

    /** No theme is installed here. */
    function wp_get_theme(string $folder): object
    {
        return new class {
            public function exists(): bool
            {
                return false;
            }
        };
    }
}

namespace {
    // Global, as in WordPress: UpdatesTest declares its own in the namespace, and cannot where one stands already. Which
    // file is read first differs between runs.
    function esc_url(string $url): string
    {
        return htmlspecialchars($url, ENT_QUOTES);
    }
}
