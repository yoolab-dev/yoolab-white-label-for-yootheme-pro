<?php

declare(strict_types=1);

namespace WhiteLabel\Listener;

use WhiteLabel\Guard;
use WhiteLabel\Log;
use WhiteLabel\Platform;
use WhiteLabel\ProtectedKeyStore;
use WhiteLabel\SaveGuard;
use WhiteLabel\Texts;
use YOOtheme\Http\Exception;
use YOOtheme\Storage;

/**
 * `config.save` filter at +10, BEFORE YOOtheme's own filters: on Joomla, SaveInstallerApiKey (0)
 * writes `yootheme_apikey` to the update site as soon as it sees it.
 */
final class SaveListener
{
    /** The entry files say the same when the plugin could not start. */
    public const string REFUSED = 'White Label could not check this change, so nothing was saved. Please tell your agency.';

    public const string OUTDATED = 'YOOtheme was updated after this page was opened, so nothing was saved. Please reload the page.';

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
        // A fault costs a client the save, never the agency's settings. Someone who cannot be told apart counts as a client.
        $client = Guard::run('save guard', fn(): bool => $this->platform->settings()->hideTechnical && $this->platform->isClient(), true);
        if (!$client) {
            return $values;
        }

        try {
            return $this->guard($values);
        } catch (Exception $e) {
            throw $e; // an answer for the client, not a fault
        } catch (\Throwable $e) {
            Guard::log('save guard', $e);

            throw new Exception(503, $this->text(self::REFUSED));
        }
    }

    /** The client reads this. A fault here leaves it in English; the save stays refused. */
    private function text(string $english): string
    {
        return Guard::run('texts', fn(): string => (new Texts($this->platform->locale()))->get($english), $english);
    }

    /**
     * @param array<mixed> $values
     * @return array<mixed>
     */
    private function guard(array $values): array
    {
        $stored = $this->platform->storedThemeConfig();
        if (SaveGuard::outdated($values, $stored)) {
            throw new Exception(409, $this->text(self::OUTDATED));
        }
        $result = SaveGuard::apply($values, $stored, ProtectedKeyStore::load($this->storage));

        if ($result['reset'] !== []) {
            // Key names only, never values: one of them is the API key.
            Log::write('WARN', 'protected_keys_reset', ['keys' => $result['reset']]);
        }

        return $result['values'];
    }
}
