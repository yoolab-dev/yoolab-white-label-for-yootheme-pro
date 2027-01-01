<?php

declare(strict_types=1);

defined('_JEXEC') or exit;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Event\Model\BeforeSaveEvent;
use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use Joomla\Event\DispatcherInterface;
use Joomla\Event\Priority;
use Joomla\Event\SubscriberInterface;
use Joomla\Plugin\System\WhiteLabel\Extension\WhiteLabel;
use YOOtheme\Application;
use YOOtheme\Config;
use YOOtheme\Event;
use YOOtheme\Http\Exception;

use function YOOtheme\app;

return new class () implements ServiceProviderInterface {
    private const string MESSAGE = 'White Label could not check this change, so nothing was saved. Please tell your agency.';

    public function register(Container $container): void
    {
        $container->set(PluginInterface::class, static function (Container $container): PluginInterface {
            $dispatcher = $container->get(DispatcherInterface::class);
            // Joomla's container promises nothing about what it returns; without a dispatcher it runs no plugin at all.
            $dispatcher instanceof DispatcherInterface || throw new \UnexpectedValueException('Joomla has no event dispatcher');
            $config = [];
            foreach ((array) PluginHelper::getPlugin('system', 'whitelabel') as $name => $value) {
                $config[(string) $name] = $value;
            }
            // Only read after a fault, so not worth a class of their own.
            $lock = static fn(\Throwable $e) => self::lock($e, $dispatcher, $config);
            $refuse = static fn(BeforeSaveEvent $event) => self::refuse($event, $config);
            try {
                // Here and not in onAfterInitialise: when a request fails before that event, Joomla's error page still calls
                // onBeforeCompileHead, and a missing class there would hide the original error.
                $autoload = dirname(__DIR__) . '/modules/whitelabel/autoload.php';
                // Requiring a missing file ends the request; no catch would see it.
                is_file($autoload) || throw new \RuntimeException('Missing file: autoload.php');
                require_once $autoload;
                $plugin = new WhiteLabel($config, $lock, $refuse);
            } catch (\Throwable $e) { // a file is missing or cut short, after an interrupted update for example
                $plugin = self::locked($config, static fn() => $lock($e), $refuse);
            }
            $plugin->setApplication(Factory::getApplication());

            return $plugin;
        });
    }

    /**
     * The site and the agency go on without the plugin. Nobody can check what a client saves then, so clients save no theme
     * settings and do not get the API key. No other file of ours can be relied on here.
     *
     * @param array<string, mixed> $config
     */
    private static function lock(\Throwable $e, DispatcherInterface $dispatcher, array $config): void
    {
        error_log('whitelabel ' . json_encode(['event' => 'failed', 'level' => 'error', 'where' => 'boot', 'error' => $e::class, 'message' => $e->getMessage(), 'at' => basename($e->getFile()) . ':' . $e->getLine()], JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));

        if (class_exists(Application::class, false)) {
            Event::on('config.save', static fn(array $values): array => self::client($config) ? throw new Exception(503, self::message()) : $values, 10);
            // Before YOOtheme prints the customizer data (priority 0).
            $dispatcher->addListener('onBeforeCompileHead', static function () use ($config): void {
                self::client($config) && app(Config::class)->del('customizer.config.yootheme_apikey');
            }, 10);
        }
    }

    /**
     * Only the agency changes this plugin's options; a client changes no style of YOOtheme.
     *
     * @param array<string, mixed> $config
     */
    private static function refuse(BeforeSaveEvent $event, array $config): void
    {
        $table = $event->getItem();
        $refused = match ($event->getContext()) {
            'com_plugins.plugin' => ($table->element ?? null) === 'whitelabel' && ($table->folder ?? null) === 'system' && !self::agency($config),
            'com_templates.style' => ($table->template ?? null) === 'yootheme' && self::client($config),
            default => false,
        };
        if ($refused) {
            $event->addResult(false);
            // Joomla's models show what the table says. The method leaves with Joomla 7; the save is refused either way.
            if (method_exists($table, 'setError')) {
                $table->setError(self::message());
            }
        }
    }

    /** MESSAGE in the user's language, from the plugin's language file, which Joomla reads. Without it, English. */
    private static function message(): string
    {
        try {
            $app = Factory::getApplication();
            $language = $app instanceof CMSApplication ? $app->getLanguage() : null;
            $language?->load('plg_system_whitelabel', dirname(__DIR__));

            return $language?->hasKey('PLG_SYSTEM_WHITELABEL_REFUSED') ? Text::_('PLG_SYSTEM_WHITELABEL_REFUSED') : self::MESSAGE;
        } catch (\Throwable) { // the save must be refused, whatever the words
            return self::MESSAGE;
        }
    }

    /**
     * As in JoomlaPlatform, and the switch as in Settings::hides(): only a clear no shows clients the panels.
     *
     * @param array<string, mixed> $config
     */
    private static function client(array $config): bool
    {
        $hide = defined('WHITELABEL_HIDE_TECHNICAL') ? constant('WHITELABEL_HIDE_TECHNICAL') : self::params($config)['hide_technical'] ?? true;
        $hide = $hide !== false && !(is_scalar($hide) && in_array(strtolower(trim((string) $hide)), ['0', 'false', 'no', 'off'], true));

        return $hide && !self::agency($config);
    }

    /** @param array<string, mixed> $config */
    private static function agency(array $config): bool
    {
        $action = defined('WHITELABEL_AGENCY_CAP') ? constant('WHITELABEL_AGENCY_CAP') : self::params($config)['agency_capability'] ?? 'core.admin';
        $user = Factory::getApplication()->getIdentity();

        return is_string($action) && $user !== null && $user->authorise($action);
    }

    /**
     * @param array<string, mixed> $config
     * @return array<mixed>
     */
    private static function params(array $config): array
    {
        $params = is_string($config['params'] ?? null) ? json_decode($config['params'], true) : null;

        return is_array($params) ? $params : [];
    }

    /**
     * Stands in for the plugin when it cannot be loaded.
     *
     * @param array<string, mixed> $config
     * @param \Closure(): void $lock
     * @param \Closure(BeforeSaveEvent): void $refuse
     */
    private static function locked(array $config, \Closure $lock, \Closure $refuse): CMSPlugin
    {
        $plugin = new class ($config) extends CMSPlugin implements SubscriberInterface {
            public ?\Closure $lock = null;
            public ?\Closure $refuse = null;

            /** @return array<string, string|array{string, int}> */
            public static function getSubscribedEvents(): array
            {
                return ['onAfterInitialise' => ['onAfterInitialise', Priority::NORMAL], 'onExtensionBeforeSave' => 'onExtensionBeforeSave'];
            }

            public function onAfterInitialise(): void
            {
                $this->lock === null || ($this->lock)();
            }

            public function onExtensionBeforeSave(BeforeSaveEvent $event): void
            {
                $this->refuse === null || ($this->refuse)($event);
            }
        };
        $plugin->lock = $lock;
        $plugin->refuse = $refuse;

        return $plugin;
    }
};
