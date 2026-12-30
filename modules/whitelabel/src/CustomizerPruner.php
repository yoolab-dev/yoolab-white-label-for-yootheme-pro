<?php

declare(strict_types=1);

namespace WhiteLabel;

/** Removes technical panels, help lists and YOOtheme's news from the customizer config array (client view). */
final class CustomizerPruner
{
    /**
     * @param array<mixed> $customizer value of config `customizer`
     * @return array<mixed>
     */
    public static function prune(array $customizer, bool $hideTechnical, bool $hideHelp): array
    {
        if ($hideTechnical) {
            $hidden = PanelFields::hiddenPanels($customizer);
            $customizer = self::without($customizer, ['sections', 'settings', 'fields', 'settings', 'items'], ProtectedKeys::MENU_ITEMS);
            $customizer = self::without($customizer, ['panels'], $hidden);
        }

        if ($hideHelp) {
            // Set for the first user who opens the customizer after a YOOtheme update: opens the
            // "What's New in YOOtheme Pro" modal. The agency still finds it in Settings → About.
            unset($customizer['news']);
        }

        // YOOtheme renders a help button only where a `help` list exists, so removing every list
        // also removes the buttons and the hard-coded "Support Center" link of the help modal.
        return $hideHelp ? self::stripHelp($customizer) : $customizer;
    }

    /**
     * @param array<mixed> $node
     * @param list<string> $path
     * @param list<string> $names removed from the list at $path
     * @return array<mixed>
     */
    private static function without(array $node, array $path, array $names): array
    {
        $part = array_shift($path);
        if ($part === null) {
            return array_diff_key($node, array_flip($names));
        }
        if (is_array($node[$part] ?? null)) {
            $node[$part] = self::without($node[$part], $path, $names);
        }

        return $node;
    }

    /**
     * @param array<mixed> $node
     * @return array<mixed>
     */
    private static function stripHelp(array $node): array
    {
        foreach ($node as $key => $value) {
            if ($key === 'help' && is_array($value)) {
                unset($node[$key]);
            } elseif (is_array($value)) {
                $node[$key] = self::stripHelp($value);
            }
        }

        return $node;
    }
}
