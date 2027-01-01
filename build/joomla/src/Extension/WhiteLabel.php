<?php

declare(strict_types=1);

namespace Joomla\Plugin\System\WhiteLabel\Extension;

defined('_JEXEC') or exit;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Event\Model\BeforeSaveEvent;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Event\Priority;
use Joomla\Event\SubscriberInterface;
use WhiteLabel\Guard;
use WhiteLabel\IconAssets;
use WhiteLabel\Joomla\BrandLanguage;
use WhiteLabel\Joomla\JoomlaPlatform;
use WhiteLabel\Log;
use WhiteLabel\SaveGuard;
use WhiteLabel\Texts;
use WhiteLabel\Typed;
use YOOtheme\Application;

// Based on the YOOtheme Starter Plugin entry file (MIT, see NOTICE).
final class WhiteLabel extends CMSPlugin implements SubscriberInterface
{
    /**
     * @param array<string, mixed> $config
     * @param \Closure(\Throwable): void $lock guards the customizer without any class of ours (services/provider.php)
     * @param \Closure(BeforeSaveEvent): void $refuse refuses a save by anyone but the agency, likewise
     */
    public function __construct(array $config, private readonly \Closure $lock, private readonly \Closure $refuse)
    {
        parent::__construct($config);
    }

    /** @return array<string, string|array{string, int}> */
    public static function getSubscribedEvents(): array
    {
        return [
            // YOOtheme boots at onAfterInitialise with Priority::HIGH; run right after it.
            'onAfterInitialise' => ['onAfterInitialise', Priority::NORMAL],
            'onExtensionBeforeSave' => 'onExtensionBeforeSave',
            'onBeforeCompileHead' => 'onBeforeCompileHead',
        ];
    }

    public function onAfterInitialise(): void
    {
        // Admin labels do not depend on YOOtheme being booted in this request.
        Guard::run('admin language', $this->nameInAdmin(...));

        // YOOtheme Pro is not installed: stay inert.
        if (!class_exists(Application::class, false)) {
            return;
        }

        try {
            Application::getInstance()->load(dirname(__DIR__, 2) . '/modules/*/bootstrap.php');
        } catch (\Throwable $e) {
            ($this->lock)($e);
        }
    }

    private function nameInAdmin(): void
    {
        $app = $this->getApplication();
        if (!$app instanceof CMSApplication || !$app->isClient('administrator')) {
            return;
        }

        $platform = new JoomlaPlatform();
        $settings = $platform->settings();
        $language = $app->getLanguage();
        if ($settings->hasBrand() && $language !== null) {
            try {
                BrandLanguage::load($language, $settings->brand, $platform->cacheDir());
            } catch (\RuntimeException $e) {
                Log::write('WARN', 'admin_language_unavailable', ['reason' => $e->getMessage()]);
            }
        }
    }

    /**
     * The agency icon on YOOtheme's administrator menu item and quick icon (`mod_yootheme_link`), which
     * render whether or not YOOtheme is booted in the request.
     */
    public function onBeforeCompileHead(): void
    {
        Guard::run('admin icon', function (): void {
            $app = $this->getApplication();
            $document = $app instanceof CMSApplication ? $app->getDocument() : null;
            if (!$app instanceof CMSApplication || !$app->isClient('administrator') || !$document instanceof HtmlDocument) {
                return;
            }

            $platform = new JoomlaPlatform();
            $icon = $platform->settings()->icon;
            $url = $icon !== '' ? $platform->imageUrl($icon) : '';
            if ($url !== '') {
                $document->getWebAssetManager()->addInlineStyle(IconAssets::joomla($url));
            }
        });
    }

    /** Saves outside YOOtheme's customizer, which its `config.save` guard never sees. A fault costs a client the save. */
    public function onExtensionBeforeSave(BeforeSaveEvent $event): void
    {
        try {
            match ($event->getContext()) {
                'com_plugins.plugin' => $this->guardOptions($event),
                'com_templates.style' => $this->guardStyle($event),
                default => null,
            };
        } catch (\Throwable $e) {
            Guard::log('save guard', $e);
            ($this->refuse)($event);
        }
    }

    /** This plugin's own options (com_plugins): agency only, or a client could switch the guard off. */
    private function guardOptions(BeforeSaveEvent $event): void
    {
        $table = $event->getItem();
        if (($table->element ?? null) !== 'whitelabel' || ($table->folder ?? null) !== 'system' || (new JoomlaPlatform())->isAgency()) {
            return;
        }

        Log::write('WARN', 'settings_change_refused', ['user' => Factory::getApplication()->getIdentity()?->id]);
        $event->addResult(false);
        // Joomla's models show what the table says. The method leaves with Joomla 7; the save is refused either way.
        if (method_exists($table, 'setError')) {
            $table->setError((new Texts((new JoomlaPlatform())->locale()))->get('White Label: only the agency may change these settings.'));
        }
    }

    /** A template style saved through com_templates (`jform[params][config]`): same guard as the customizer save. */
    private function guardStyle(BeforeSaveEvent $event): void
    {
        $table = $event->getItem();
        $platform = new JoomlaPlatform();
        if (($table->template ?? null) !== 'yootheme' || !$platform->settings()->hideTechnical || !$platform->isClient()) {
            return;
        }
        // Every Joomla table is one; anything else could not be put right below, so the save is refused (onExtensionBeforeSave).
        $table instanceof \stdClass || throw new \UnexpectedValueException('the style is no table');

        // YOOtheme is not booted in com_templates requests: read its storage from the database.
        $keys = JoomlaPlatform::protectedKeys();
        $stored = JoomlaPlatform::styleConfig($event->getIsNew() ? 0 : Typed::int($table->id ?? 0));
        $result = SaveGuard::style(Typed::string($table->params ?? ''), $stored, $keys);
        if ($result === null) {
            return;
        }

        $table->params = $result['params'];
        if ($result['reset'] !== []) {
            Log::write('WARN', 'protected_keys_reset', ['keys' => $result['reset'], 'via' => 'com_templates']);
        }
    }
}
