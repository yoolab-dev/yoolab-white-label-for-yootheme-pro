<?php

declare(strict_types=1);

namespace WhiteLabel\Listener;

use WhiteLabel\CustomizerPruner;
use WhiteLabel\Guard;
use WhiteLabel\Log;
use WhiteLabel\LogoAssets;
use WhiteLabel\PanelFields;
use WhiteLabel\Platform;
use WhiteLabel\ProtectedKeyStore;
use WhiteLabel\Strings;
use YOOtheme\Config;
use YOOtheme\Metadata;
use YOOtheme\Storage;
use YOOtheme\Translator;

/**
 * `customizer.init` at -15: after YOOtheme loads its strings and sets `customizer.name` (0) and after
 * extensions add their fields (commonly -10, e.g. YOOedge Images), before YOOtheme exports the
 * config and translator resources to JavaScript (-20). `bin/audit` checks these priorities.
 */
final class CustomizerListener
{
    public function __construct(
        private readonly Config $config,
        private readonly Translator $translator,
        private readonly Metadata $metadata,
        private readonly Platform $platform,
        private readonly Storage $storage,
    ) {}

    /** Two parts, so a fault in the brand does not uncover the panels. */
    public function handle(): void
    {
        Guard::run('brand', $this->brand(...));
        Guard::run('panels', $this->hidePanels(...));
    }

    private function brand(): void
    {
        $settings = $this->platform->settings();
        $logo = $settings->logo !== '' ? $this->platform->imageUrl($settings->logo) : '';

        if ($settings->hasBrand() || $logo !== '') {
            $this->metadata->set('script:whitelabel-logo', LogoAssets::script($settings->brand, $logo));
        }

        if ($settings->helpUrl !== '') {
            $this->config->set('customizer.help', $settings->helpUrl);
        }

        if ($settings->hasBrand()) {
            $this->config->set('customizer.name', $settings->brand);

            try {
                $localized = Strings::localized($this->translator->trans(...));
                $this->translator->addResource(Strings::file($settings->brand, $this->platform->cacheDir(), $localized));
            } catch (\RuntimeException $e) {
                // Degraded: the name and logo are still rebranded, only translated strings are not.
                Log::write('WARN', 'strings_unavailable', ['reason' => $e->getMessage()]);
            }
        }
    }

    private function hidePanels(): void
    {
        $settings = $this->platform->settings();
        $customizer = $this->config->get('customizer');
        if (!is_array($customizer)) {
            return;
        }

        if ($settings->hideTechnical) {
            // Before pruning: the save request needs the keys of the panels about to be removed.
            // On its own, so a fault here (another plugin's field, a database that refuses the write) does not uncover the panels:
            // the save request then goes by the keys stored before, and by the fixed list.
            Guard::run('protected keys', fn() => ProtectedKeyStore::save($this->storage, PanelFields::keys($customizer)));
        }

        if (($settings->hideTechnical || $settings->hideHelp) && $this->platform->isClient()) {
            $this->config->set('customizer', CustomizerPruner::prune($customizer, $settings->hideTechnical, $settings->hideHelp));
        }
    }
}
