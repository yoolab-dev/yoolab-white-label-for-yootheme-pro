<?php

declare(strict_types=1);

namespace WhiteLabel\Joomla;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use WhiteLabel\Platform;
use WhiteLabel\ProtectedKeyStore;
use WhiteLabel\Settings;
use WhiteLabel\Typed;
use YOOtheme\Config;

use function YOOtheme\app;

/**
 * Joomla: settings are this plugin's params (its options form); locks are the WHITELABEL_*
 * constants, which an agency defines in defines.php / administrator/defines.php.
 * Agency = the ACL action `core.admin` (Super Users) unless WHITELABEL_AGENCY_CAP says otherwise.
 */
final class JoomlaPlatform implements Platform
{
    public const AGENCY_DEFAULT = 'core.admin';

    private ?Settings $settings = null;

    public function settings(): Settings
    {
        if ($this->settings === null) {
            $plugin = PluginHelper::getPlugin('system', 'whitelabel');
            $params = is_object($plugin) && isset($plugin->params) ? json_decode(Typed::string($plugin->params), true) : [];
            $params = is_array($params) ? $params : [];

            $this->settings = Settings::from($params + [Settings::AGENCY_CAPABILITY => self::AGENCY_DEFAULT], self::locks());
        }

        return $this->settings;
    }

    public function isClient(): bool
    {
        $user = Factory::getApplication()->getIdentity();

        // core.edit on com_templates is the permission YOOtheme checks to open the customizer.
        return $user !== null
            && $user->authorise('core.edit', 'com_templates')
            && !$user->authorise($this->settings()->agencyCapability);
    }

    public function isAgency(): bool
    {
        $user = Factory::getApplication()->getIdentity();

        return $user !== null && $user->authorise($this->settings()->agencyCapability);
    }

    public function storedThemeConfig(): array
    {
        return Typed::map(self::styleConfig(Typed::int(app(Config::class)->get('theme.id'))));
    }

    /**
     * Protected keys for saves outside the customizer (com_templates), where YOOtheme is not booted:
     * reads YOOtheme's storage straight from the custom_data of its system plugin.
     *
     * @return list<string>
     */
    public static function protectedKeys(): array
    {
        $db = self::database();
        $query = $db->createQuery()->select('custom_data')->from('#__extensions')->where("element = 'yootheme'")->where("folder = 'system'");
        $storage = json_decode(Typed::string($db->setQuery($query)->loadResult()), true);

        return ProtectedKeyStore::merge(is_array($storage) ? ($storage[ProtectedKeyStore::STORAGE_KEY] ?? null) : null);
    }

    /**
     * Theme config stored in a template style; `$id = 0` reads the site's default YOOtheme style
     * (the baseline for a new style a client creates, e.g. "Save as Copy").
     *
     * @return array<mixed>
     */
    public static function styleConfig(int $id): array
    {
        $db = self::database();
        $query = $db->createQuery()->select('params')->from('#__template_styles');
        if ($id > 0) {
            $query->where('id = :id')->bind(':id', $id);
        } else {
            $query->where('client_id = 0')->where("template = 'yootheme'")->order('home DESC, id');
        }
        $params = json_decode(Typed::string($db->setQuery($query, 0, 1)->loadResult()), true);
        $config = is_array($params) ? json_decode(Typed::string($params['config'] ?? ''), true) : null;

        return is_array($config) ? $config : [];
    }

    /** Joomla's container promises nothing about what it returns. createQuery() is on every driver, on both Joomla lines; the interface has it from Joomla 6 on. */
    private static function database(): DatabaseDriver
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);

        return $db instanceof DatabaseDriver ? $db : throw new \UnexpectedValueException('Joomla has no database');
    }

    public function imageUrl(string $ref): string
    {
        return self::imagePath($ref, JPATH_ROOT) !== null
            ? rtrim(Uri::root(true), '/') . '/' . implode('/', array_map('rawurlencode', explode('/', $ref)))
            : '';
    }

    /**
     * The file behind a `media` field value (a path under `images/`, Settings::validate), or null when
     * it is missing or resolves outside `images/` (e.g. through a symlink).
     */
    public static function imagePath(string $ref, string $root): ?string
    {
        if (!str_starts_with($ref, 'images/')) {
            return null;
        }
        $images = realpath($root . '/images');
        $file = realpath($root . '/' . $ref);

        return $images !== false && $file !== false && str_starts_with($file, $images . DIRECTORY_SEPARATOR) && is_file($file)
            ? $file
            : null;
    }

    public function locale(): string
    {
        $app = Factory::getApplication();

        return $app instanceof CMSApplication ? $app->getLanguage()?->getTag() ?? '' : '';
    }

    public function cacheDir(): string
    {
        // Regenerated on demand, so Joomla's "Clear Cache" is harmless.
        return JPATH_ROOT . '/cache/whitelabel';
    }

    /** @return array<string, mixed> */
    public static function locks(): array
    {
        $locks = [];
        foreach (self::LOCKS as $constant => $field) {
            if (defined($constant)) {
                $locks[$field] = constant($constant);
            }
        }

        return $locks;
    }

    private const LOCKS = [
        'WHITELABEL_NAME' => Settings::BRAND,
        'WHITELABEL_HELP_URL' => Settings::HELP_URL,
        'WHITELABEL_HIDE_TECHNICAL' => Settings::HIDE_TECHNICAL,
        'WHITELABEL_HIDE_HELP' => Settings::HIDE_HELP,
        'WHITELABEL_AGENCY_CAP' => Settings::AGENCY_CAPABILITY,
        'WHITELABEL_LOGO' => Settings::LOGO,
        'WHITELABEL_ICON' => Settings::ICON,
    ];
}
