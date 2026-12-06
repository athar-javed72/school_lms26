<?php

declare(strict_types=1);

namespace Modules\Settings\Actions;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Core\Enums\FilePurpose;
use Modules\Core\Models\StoredFile;
use Modules\Core\Services\FileStorageService;
use Modules\Core\Services\ImageProcessor;
use Modules\Settings\Data\AccentScale;
use Modules\Settings\Enums\SettingScope;
use Modules\Settings\Services\BrandingService;

final class SaveBranding
{
    public function __construct(
        private readonly UpdateSetting $settings,
        private readonly BrandingService $branding,
        private readonly FileStorageService $files,
        private readonly ImageProcessor $images,
    ) {}

    public function execute(
        string $color,
        ?UploadedFile $logo,
        ?string $reason,
        int $userId,
        int $organizationId,
    ): AccentScale {
        $scale = $this->branding->generate($color);
        $this->settings->execute(
            'branding.brand_color',
            SettingScope::Organization,
            $organizationId,
            $scale->brand,
            $reason,
            $userId,
        );
        $this->settings->execute(
            'branding.accent_scale',
            SettingScope::Organization,
            $organizationId,
            [
                'steps' => $scale->steps,
                'gates' => $scale->gates,
                'hue_warning' => $scale->hueWarning,
            ],
            $reason,
            $userId,
        );

        if ($logo !== null) {
            $original = $this->files->store($logo, FilePurpose::Photo, 'settings', null, 'logo');
            $variants = ['original' => $original->id];
            foreach ([
                'bar' => 32,
                'signin' => 64,
                'pdf' => 68,
                'id_card' => 40,
            ] as $name => $height) {
                $variants[$name] = $this->storeVariant($logo, $original, $name, $height)->id;
            }

            $this->settings->execute('branding.logo_file_id', SettingScope::Organization, $organizationId, $original->id, $reason, $userId);
            $this->settings->execute('branding.logo_variants', SettingScope::Organization, $organizationId, $variants, $reason, $userId);
        }

        return $scale;
    }

    private function storeVariant(UploadedFile $logo, StoredFile $original, string $name, int $height): StoredFile
    {
        $bytes = Storage::disk($original->disk)->get($original->path);
        if (! is_string($bytes)) {
            return $original;
        }

        $extension = strtolower($logo->getClientOriginalExtension());
        if ($extension === 'jpeg') {
            $extension = 'jpg';
        }

        $processed = $this->images->process($bytes, $extension, 1600, $height);
        $temporary = tempnam(sys_get_temp_dir(), 'logo');
        if ($temporary === false) {
            return $original;
        }

        file_put_contents($temporary, $processed->contents);
        $upload = new UploadedFile($temporary, $name.'.'.$extension, $processed->mimeType, null, true);

        try {
            return $this->files->store($upload, FilePurpose::Photo, 'settings', null, 'logo-'.$name);
        } finally {
            @unlink($temporary);
        }
    }
}
