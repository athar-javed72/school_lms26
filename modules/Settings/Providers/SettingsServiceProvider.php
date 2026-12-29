<?php

declare(strict_types=1);

namespace Modules\Settings\Providers;

use Illuminate\Contracts\Translation\Loader;
use Illuminate\Support\Facades\View;
use Modules\Core\Contracts\Navigation\NavigationItem;
use Modules\Core\Contracts\Navigation\NavigationRegistry;
use Modules\Core\Contracts\OrganizationSettingsApplicator;
use Modules\Core\Contracts\SettingReader;
use Modules\Core\Contracts\TranslationOverrideWriter;
use Modules\Core\Http\CspNonce;
use Modules\Core\Support\ModuleServiceProvider;
use Modules\Core\Tenancy\TenantContext;
use Modules\Settings\Data\AccentScale;
use Modules\Settings\Definitions\Settings as FoundationSettings;
use Modules\Settings\Enums\SettingType;
use Modules\Settings\Models\PlatformSetting;
use Modules\Settings\Models\Setting;
use Modules\Settings\Models\TranslationOverride;
use Modules\Settings\Services\BrandingService;
use Modules\Settings\Services\ConfiguredSettingReader;
use Modules\Settings\Services\OklchColor;
use Modules\Settings\Services\OrganizationSettingsApplicator as SettingsApplicator;
use Modules\Settings\Services\OverrideTranslationLoader;
use Modules\Settings\Services\SettingResolver;
use Modules\Settings\Services\TranslationOverrideWriterService;
use Modules\Settings\Support\SettingRegistry;

final class SettingsServiceProvider extends ModuleServiceProvider
{
    protected string $moduleKey = 'settings';

    public function register(): void
    {
        $this->app->singleton(SettingRegistry::class);
        $this->app->singleton(OklchColor::class);
        $this->app->singleton(BrandingService::class);
        $this->app->singleton(SettingResolver::class);
        $this->app->singleton(SettingReader::class, ConfiguredSettingReader::class);
        $this->app->singleton(OrganizationSettingsApplicator::class, SettingsApplicator::class);
        $this->app->singleton(TranslationOverrideWriter::class, TranslationOverrideWriterService::class);

        $this->app->extend('translation.loader', static function (mixed $loader): OverrideTranslationLoader {
            if (! $loader instanceof Loader) {
                throw new \InvalidArgumentException('Translation loader is not bound.');
            }

            return new OverrideTranslationLoader($loader);
        });
    }

    protected function routeFiles(): array
    {
        return ['app'];
    }

    protected function morphMap(): array
    {
        return [
            'setting' => Setting::class,
            'translation_override' => TranslationOverride::class,
            'platform_setting' => PlatformSetting::class,
        ];
    }

    protected function contributions(): void
    {
        /** @var SettingRegistry $registry */
        $registry = $this->app->make(SettingRegistry::class);
        FoundationSettings::register($registry);
        $this->registerContributedSettings($registry);

        /** @var NavigationRegistry $navigation */
        $navigation = $this->app->make(NavigationRegistry::class);
        $navigation->add(new NavigationItem(
            portal: 'app',
            group: 'settings',
            labelKey: 'settings::navigation.settings',
            route: 'app.settings.settings.index',
            permission: 'settings.setting.view',
            moduleKey: 'settings',
            sortOrder: 240,
            icon: 'settings',
        ));

        View::composer(
            ['layouts.app', 'layouts.platform', 'layouts.auth', 'layouts.guardian', 'layouts.student', 'layouts.public'],
            function (mixed $view): void {
                if (! $view instanceof \Illuminate\View\View) {
                    return;
                }

                $context = app(TenantContext::class);
                if (! $context->hasOrganization()) {
                    return;
                }

                $css = $this->accentCss();
                if ($css === null) {
                    return;
                }

                $view->with('accentStyle', $css);
                $view->with('cspNonce', app(CspNonce::class)->current());
            },
        );
    }

    private function registerContributedSettings(SettingRegistry $registry): void
    {
        /** @var array<string, array{folder?: mixed}> $modules */
        $modules = config('modules', []);

        foreach ($modules as $meta) {
            $folder = $meta['folder'] ?? null;
            if (! is_string($folder) || $folder === '' || $folder === 'Settings') {
                continue;
            }

            $class = "Modules\\{$folder}\\Definitions\\Settings";
            if (! class_exists($class) || ! method_exists($class, 'definitions')) {
                continue;
            }

            /** @var list<array<string, mixed>> $definitions */
            $definitions = $class::definitions();
            foreach ($definitions as $entry) {
                $type = SettingType::from((string) $entry['type']);
                $registry->definition(
                    key: (string) $entry['key'],
                    type: $type,
                    default: $entry['default'] ?? null,
                    scopes: is_array($entry['scopes'] ?? null) ? array_values($entry['scopes']) : ['organization'],
                    tightenOnly: (bool) ($entry['tighten_only'] ?? false),
                    category: (string) ($entry['category'] ?? 'general'),
                    labelKey: (string) ($entry['label_key'] ?? $entry['key']),
                    helpKey: (string) ($entry['help_key'] ?? $entry['label_key'] ?? $entry['key']),
                    rules: is_array($entry['rules'] ?? null) ? array_values($entry['rules']) : [],
                    options: is_array($entry['options'] ?? null) ? array_values($entry['options']) : [],
                    tightenDirection: (string) ($entry['tighten_direction'] ?? 'max'),
                    managed: (bool) ($entry['managed'] ?? false),
                    formView: is_string($entry['form_view'] ?? null) ? $entry['form_view'] : null,
                    validator: is_string($entry['validator'] ?? null) ? $entry['validator'] : null,
                );
            }
        }
    }

    private function accentCss(): ?string
    {
        /** @var SettingResolver $resolver */
        $resolver = app(SettingResolver::class);
        /** @var BrandingService $branding */
        $branding = app(BrandingService::class);

        $stored = $resolver->get('branding.accent_scale');
        if (is_array($stored) && isset($stored['steps']) && is_array($stored['steps'])) {
            /** @var array<int, string> $steps */
            $steps = $stored['steps'];
            /** @var array<string, float> $gates */
            $gates = is_array($stored['gates'] ?? null) ? $stored['gates'] : [];
            $color = $resolver->get('branding.brand_color', '#7C4CD5');

            return $branding->css(new AccentScale(
                brand: is_string($color) ? $color : '#7C4CD5',
                steps: $steps,
                gates: $gates,
                hueWarning: (bool) ($stored['hue_warning'] ?? false),
                hue: 0,
            ));
        }

        $color = $resolver->get('branding.brand_color', '#7C4CD5');
        if (! is_string($color) || $color === '') {
            return null;
        }

        return $branding->css($branding->generate($color));
    }
}
