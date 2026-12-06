<?php

declare(strict_types=1);

namespace Modules\Settings\Definitions;

use Modules\Settings\Enums\SettingType;
use Modules\Settings\Support\SettingRegistry;

final class Settings
{
    public static function register(SettingRegistry $registry): void
    {
        $staffIdle = (int) config('security.session.idle_minutes.staff', 30);
        $sensitiveIdle = (int) config('security.session.idle_minutes.sensitive', 15);

        $registry->definition(
            key: 'security.idle_minutes_staff',
            type: SettingType::Int,
            default: $staffIdle,
            scopes: ['organization', 'institution', 'branch'],
            tightenOnly: true,
            category: 'security',
            labelKey: 'settings::definitions.idle_staff',
            helpKey: 'settings::definitions.idle_staff_help',
            rules: ['integer', 'min:1', 'max:'.$staffIdle],
            tightenDirection: 'min',
        );

        $registry->definition(
            key: 'security.idle_minutes_sensitive',
            type: SettingType::Int,
            default: $sensitiveIdle,
            scopes: ['organization', 'institution', 'branch'],
            tightenOnly: true,
            category: 'security',
            labelKey: 'settings::definitions.idle_sensitive',
            helpKey: 'settings::definitions.idle_sensitive_help',
            rules: ['integer', 'min:1', 'max:'.$sensitiveIdle],
            tightenDirection: 'min',
        );

        $registry->definition(
            key: 'localization.default_locale',
            type: SettingType::Enum,
            default: 'en',
            scopes: ['organization'],
            tightenOnly: false,
            category: 'localization',
            labelKey: 'settings::definitions.default_locale',
            helpKey: 'settings::definitions.default_locale_help',
            rules: ['in:en,ur'],
            options: ['en', 'ur'],
        );

        $registry->definition(
            key: 'localization.number_grouping',
            type: SettingType::Enum,
            default: 'international',
            scopes: ['organization'],
            tightenOnly: false,
            category: 'localization',
            labelKey: 'settings::definitions.number_grouping',
            helpKey: 'settings::definitions.number_grouping_help',
            rules: ['in:international,south_asian'],
            options: ['international', 'south_asian'],
        );

        $registry->definition(
            key: 'localization.date_format',
            type: SettingType::Enum,
            default: 'd M Y',
            scopes: ['organization'],
            tightenOnly: false,
            category: 'localization',
            labelKey: 'settings::definitions.date_format',
            helpKey: 'settings::definitions.date_format_help',
            rules: ['in:d M Y,d/m/Y,Y-m-d'],
            options: ['d M Y', 'd/m/Y', 'Y-m-d'],
        );

        $registry->definition(
            key: 'localization.currency_label',
            type: SettingType::String,
            default: 'Rs',
            scopes: ['organization'],
            tightenOnly: false,
            category: 'localization',
            labelKey: 'settings::definitions.currency_label',
            helpKey: 'settings::definitions.currency_label_help',
            rules: ['string', 'max:12'],
        );

        $registry->definition(
            key: 'localization.urdu_font',
            type: SettingType::Enum,
            default: 'nastaliq',
            scopes: ['organization'],
            tightenOnly: false,
            category: 'localization',
            labelKey: 'settings::definitions.urdu_font',
            helpKey: 'settings::definitions.urdu_font_help',
            rules: ['in:nastaliq,naskh'],
            options: ['nastaliq', 'naskh'],
        );

        $registry->definition(
            key: 'branding.brand_color',
            type: SettingType::Color,
            default: '#7C4CD5',
            scopes: ['organization'],
            tightenOnly: false,
            category: 'branding',
            labelKey: 'settings::definitions.brand_color',
            helpKey: 'settings::definitions.brand_color_help',
            rules: ['regex:/^#[0-9A-Fa-f]{6}$/'],
            managed: true,
        );

        $registry->definition(
            key: 'branding.logo_file_id',
            type: SettingType::File,
            default: null,
            scopes: ['organization'],
            tightenOnly: false,
            category: 'branding',
            labelKey: 'settings::definitions.logo',
            helpKey: 'settings::definitions.logo_help',
            managed: true,
        );

        $registry->definition(
            key: 'branding.accent_scale',
            type: SettingType::Json,
            default: null,
            scopes: ['organization'],
            tightenOnly: false,
            category: 'branding',
            labelKey: 'settings::definitions.accent_scale',
            helpKey: 'settings::definitions.accent_scale_help',
            managed: true,
        );

        $registry->definition(
            key: 'branding.logo_variants',
            type: SettingType::Json,
            default: null,
            scopes: ['organization'],
            tightenOnly: false,
            category: 'branding',
            labelKey: 'settings::definitions.logo_variants',
            helpKey: 'settings::definitions.logo_variants_help',
            managed: true,
        );
    }
}
