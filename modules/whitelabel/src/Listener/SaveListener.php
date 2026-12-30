<?php

declare(strict_types=1);

namespace WhiteLabel\Listener;

use WhiteLabel\Log;
use WhiteLabel\Platform;
use WhiteLabel\ProtectedKeyStore;
use WhiteLabel\SaveGuard;
use YOOtheme\Http\Exception;
use YOOtheme\Storage;

/**
 * `config.save` filter at +10, BEFORE YOOtheme's own filters: on Joomla, SaveInstallerApiKey (0)
 * writes `yootheme_apikey` to the update site as soon as it sees it.
 */
final class SaveListener
{
    public function __construct(
        private readonly Platform $platform,
        private readonly Storage $storage,
    ) {}

    /**
     * @param array<mixed> $values
     * @return array<mixed>
     */
    public function handle(array $values): array
    {
        $settings = $this->platform->settings();

        if (!$settings->hideTechnical || !$this->platform->isClient()) {
            return $values;
        }

        $stored = $this->platform->storedThemeConfig();
        if (SaveGuard::outdated($values, $stored)) {
            throw new Exception(409, 'YOOtheme was updated after this page was opened, so nothing was saved. Please reload the page.');
        }
        $result = SaveGuard::apply($values, $stored, ProtectedKeyStore::load($this->storage));

        if ($result['reset'] !== []) {
            // Key names only, never values: one of them is the API key.
            Log::write('WARN', 'protected_keys_reset', ['keys' => $result['reset']]);
        }

        return $result['values'];
    }
}
