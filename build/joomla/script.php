<?php

// Uninstall cleanup: removes the plugin's generated files (admin language file, translator strings)
// from cache/whitelabel and its derived protected keys from YOOtheme's storage (the custom_data of
// the YOOtheme system plugin). Settings live in the plugin row, which Joomla removes itself.

declare(strict_types=1);

\defined('_JEXEC') || exit;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\InstallerScriptInterface;
use Joomla\CMS\Language\Text;
use Joomla\DI\Container;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\ServiceProviderInterface;
use Joomla\Filesystem\Folder;

return new class () implements ServiceProviderInterface {
    public function register(Container $container): void
    {
        $container->set(InstallerScriptInterface::class, new class () implements InstallerScriptInterface {
            public function install(InstallerAdapter $adapter): bool
            {
                return true;
            }

            public function update(InstallerAdapter $adapter): bool
            {
                return true;
            }

            public function uninstall(InstallerAdapter $adapter): bool
            {
                $dir = JPATH_ROOT . '/cache/whitelabel';
                if (is_dir($dir)) {
                    Folder::delete($dir);
                }

                $db = Factory::getContainer()->get(DatabaseInterface::class);
                if (!$db instanceof DatabaseDriver) { // Joomla's container promises nothing about what it returns
                    return true;
                }
                $query = $db->createQuery()->select('custom_data')->from('#__extensions')->where("element = 'yootheme'")->where("folder = 'system'");
                $storage = json_decode(is_string($data = $db->setQuery($query)->loadResult()) ? $data : '', true);
                if (is_array($storage) && array_key_exists('whitelabel_protected_keys', $storage)) {
                    unset($storage['whitelabel_protected_keys']);
                    $data = (string) json_encode($storage, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                    $update = $db->createQuery()->update('#__extensions')->set('custom_data = :data')->where("element = 'yootheme'")->where("folder = 'system'")
                        ->bind(':data', $data);
                    $db->setQuery($update)->execute();
                }

                return true;
            }

            /**
             * The latest patch of every line that Joomla still maintains, on the day of the release: each site is held to
             * the minimum of its own line. The update file names the same lines (bin/build.sh, <targetplatform>).
             */
            public const JOOMLA = [5 => '5.4.12', 6 => '6.2.2'];

            public function preflight(string $type, InstallerAdapter $adapter): bool
            {
                if ($type === 'uninstall') {
                    return true;
                }

                $problems = [];
                // Joomla ignores a minimum PHP in the install manifest; this is the only guard. The plugin's
                // code targets PHP 8.4 and would break every request on older PHP with a parse error.
                if (PHP_VERSION_ID < 80400) {
                    $problems[] = $this->text('PLG_SYSTEM_WHITELABEL_NEEDS_PHP', 'PHP 8.4 or newer (this site runs %s)', PHP_VERSION);
                }
                $joomla = $this->lacks(JVERSION);
                if ($joomla !== null) {
                    $problems[] = $joomla;
                }
                if ($problems === []) {
                    return true;
                }

                $message = isset($problems[1])
                    ? $this->text('PLG_SYSTEM_WHITELABEL_NEEDS_BOTH', 'Yoolab White Label for YOOtheme Pro needs %1$s and %2$s. Nothing was installed.', ...$problems)
                    : $this->text('PLG_SYSTEM_WHITELABEL_NEEDS', 'Yoolab White Label for YOOtheme Pro needs %s. Nothing was installed.', ...$problems);
                Factory::getApplication()->enqueueMessage(htmlspecialchars($message, ENT_QUOTES, 'UTF-8'), 'error');

                return false;
            }

            /**
             * What a site on this Joomla lacks, or null. A line older than the listed ones needs the oldest of them. A newer
             * line (7) is let in: this is a minimum, the update file is what limits the lines, and a refusal here would lock
             * the plugin out on the day that line comes out.
             */
            public function lacks(string $joomla): ?string
            {
                $line = (int) $joomla;
                $oldest = min(array_keys(self::JOOMLA));
                $minimum = self::JOOMLA[$line] ?? ($line < $oldest ? self::JOOMLA[$oldest] : null);

                return $minimum !== null && version_compare($joomla, $minimum, '<') ? $this->text('PLG_SYSTEM_WHITELABEL_NEEDS_JOOMLA', 'Joomla %1$s or newer (this site runs %2$s)', $minimum, $joomla) : null;
            }

            /** In the administrator's language: Joomla has read the package's .sys.ini by now. Without it, English. */
            private function text(string $key, string $english, string ...$values): string
            {
                $app = Factory::getApplication();
                $language = $app instanceof CMSApplication ? $app->getLanguage() : null;

                return sprintf($language?->hasKey($key) ? Text::_($key) : $english, ...$values);
            }

            public function postflight(string $type, InstallerAdapter $adapter): bool
            {
                return true;
            }
        });
    }
};
