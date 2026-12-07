<?php

namespace App\Console\Commands;

use App\Models\SystemSetting;
use App\Support\PlatformBranding;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ApplyBrandingPreset extends Command
{
    protected $signature = 'branding:preset
        {preset? : A preset key from config/branding_presets.php}
        {--reset : Remove the platform branding and return to the PrivacyCure defaults}';

    protected $description = 'Apply a white-label platform branding preset (logo, icon, colors, landing image)';

    /** Platform image fields and the preset keys that feed them. */
    protected const FILES = [
        'logo_path' => 'logo',
        'icon_path' => 'icon',
        'hero_path' => 'hero',
    ];

    public function handle(): int
    {
        if ($this->option('reset')) {
            $this->deletePlatformFiles();
            SystemSetting::query()->where('key', PlatformBranding::SETTING_KEY)->delete();
            PlatformBranding::flush();
            $this->info('Platform branding removed. The PrivacyCure defaults are back.');

            return self::SUCCESS;
        }

        $presets = config('branding_presets', []);
        $key = $this->argument('preset');

        if (! $key || ! isset($presets[$key])) {
            $this->error($key ? "Unknown preset [{$key}]." : 'Name a preset to apply.');
            $this->line('Available: '.(implode(', ', array_keys($presets)) ?: 'none'));

            return self::FAILURE;
        }

        $preset = $presets[$key];

        foreach (self::FILES as $presetKey) {
            if (filled($preset[$presetKey] ?? null) && ! is_file($preset[$presetKey])) {
                $this->error("The {$presetKey} file for [{$key}] is missing: {$preset[$presetKey]}");

                return self::FAILURE;
            }
        }

        $this->deletePlatformFiles();

        $values = [
            'app_name' => $preset['app_name'] ?? null,
            'organisation_name' => $preset['organisation_name'] ?? null,
            'primary_color' => $preset['primary_color'] ?? null,
            'accent_color' => $preset['accent_color'] ?? null,
            'contacts' => $preset['contacts'] ?? [],
        ];

        foreach (self::FILES as $field => $presetKey) {
            $source = $preset[$presetKey] ?? null;
            $values[$field] = null;

            if ($source) {
                $target = 'tenant-branding/'.Str::slug($key).'-'.$presetKey.'-'.Str::lower(Str::random(8)).'.'.pathinfo($source, PATHINFO_EXTENSION);
                Storage::disk('public')->put($target, (string) file_get_contents($source));
                $values[$field] = $target;
            }
        }

        PlatformBranding::save($values);

        $this->info('Applied the '.($preset['label'] ?? $key).' branding.');
        $this->line('If images do not show, run: php artisan storage:link');

        return self::SUCCESS;
    }

    /** Remove the current platform image files so they do not pile up. */
    protected function deletePlatformFiles(): void
    {
        $settings = PlatformBranding::settings();

        foreach (array_keys(self::FILES) as $field) {
            if (filled($settings[$field] ?? null)) {
                Storage::disk('public')->delete($settings[$field]);
            }
        }
    }
}
