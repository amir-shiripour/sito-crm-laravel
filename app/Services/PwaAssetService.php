<?php

namespace App\Services;

use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Modules\Settings\Entities\Setting;
use Nwidart\Modules\Facades\Module as NModule;

class PwaAssetService
{
    public const VALID_VARIANTS = [
        'icon-192'         => ['size' => 192, 'padding' => 0.04, 'opaque' => false, 'theme_bg' => false],
        'icon-512'         => ['size' => 512, 'padding' => 0.04, 'opaque' => false, 'theme_bg' => false],
        'maskable-192'     => ['size' => 192, 'padding' => 0.10, 'opaque' => true,  'theme_bg' => true],
        'maskable-512'     => ['size' => 512, 'padding' => 0.10, 'opaque' => true,  'theme_bg' => true],
        'apple-touch-icon' => ['size' => 180, 'padding' => 0.04, 'opaque' => true,  'theme_bg' => true],
    ];

    /**
     * Fetch resolved PWA configuration merged with general system settings.
     */
    public function getConfig(): array
    {
        $settings = $this->readSettings();

        $appName = trim((string) ($settings['app_name'] ?? '')) ?: config('app.name', 'سامانه هوشمند');
        $pwaName = trim((string) ($settings['pwa_name'] ?? '')) ?: $appName;
        $pwaShortName = trim((string) ($settings['pwa_short_name'] ?? '')) ?: mb_substr($pwaName, 0, 24);
        $pwaDescription = trim((string) ($settings['pwa_description'] ?? '')) ?: "نسخه وب‌اپلیکیشن {$pwaName}";

        $themeColor = $this->normalizeHexColor($settings['pwa_theme_color'] ?? null, '#4f46e5');
        $backgroundColor = $this->normalizeHexColor($settings['pwa_background_color'] ?? null, '#0f172a');

        $enabled = ($settings['pwa_enabled'] ?? '1') !== '0';
        $promptEnabled = ($settings['pwa_install_prompt_enabled'] ?? '1') !== '0';

        $logoRelPath = trim((string) ($settings['pwa_icon'] ?? '')) ?: trim((string) ($settings['app_logo'] ?? ''));

        $defaultStart = $this->isModuleActive('FieldService') ? '/fieldservice/technician' : '/';
        $rawStart = trim((string) ($settings['pwa_start_url'] ?? ''));
        $customStart = trim((string) ($settings['pwa_custom_start_url'] ?? ''));

        if ($rawStart === 'custom') {
            $startUrl = $this->sanitizeLocalPath($customStart, $defaultStart);
        } elseif ($rawStart !== '') {
            $startUrl = $this->sanitizeLocalPath($rawStart, $defaultStart);
        } else {
            $startUrl = $defaultStart;
        }

        return [
            'enabled'          => $enabled,
            'prompt_enabled'   => $promptEnabled,
            'name'             => $pwaName,
            'short_name'       => $pwaShortName,
            'description'      => $pwaDescription,
            'theme_color'      => $themeColor,
            'background_color' => $backgroundColor,
            'start_url'        => $startUrl,
            'logo_path'        => $logoRelPath,
            'icon_version'     => $this->computeIconVersion($logoRelPath, $themeColor, $backgroundColor),
        ];
    }

    /**
     * Return available panel/module start routes for the Settings UI.
     */
    public function getAvailableStartUrlOptions(): array
    {
        $options = [
            '/'               => 'صفحه اصلی سایت (/)',
            '/user/dashboard' => 'داشبورد پنل کاربری (/user/dashboard)',
        ];

        if ($this->isModuleActive('FieldService')) {
            $options['/fieldservice/technician'] = 'کنسول تکنسین (/fieldservice/technician)';
            $options['/fieldservice/customer']   = 'پورتال مشتری (/fieldservice/customer)';
            $options['/fieldservice/b2b']        = 'پورتال سازمانی B2B (/fieldservice/b2b)';
            $options['/user/fieldservice']       = 'پنل مدیریت خدمات فنی (/user/fieldservice)';
        }

        if ($this->isModuleActive('Booking')) {
            $options['/booking'] = 'پورتال رزرواسیون (/booking)';
        }

        if ($this->isModuleActive('Properties')) {
            $options['/properties'] = 'پورتال املاک (/properties)';
        }

        if ($this->isModuleActive('Market')) {
            $options['/market'] = 'فروشگاه (/market)';
        }

        $options['custom'] = 'مسیر دلخواه (آدرس دستی)';

        return $options;
    }

    /**
     * Build dynamic app shortcuts for Android long-press menu.
     */
    public function getShortcuts(array $config): array
    {
        $shortcuts = [];
        $iconUrl = route('pwa.icon', ['variant' => 'icon-192', 'v' => $config['icon_version']]);

        if ($this->isModuleActive('FieldService')) {
            $shortcuts[] = [
                'name'       => 'کنسول تکنسین',
                'short_name' => 'تکنسین',
                'url'        => '/fieldservice/technician',
                'icons'      => [['src' => $iconUrl, 'sizes' => '192x192', 'type' => 'image/png']],
            ];
            $shortcuts[] = [
                'name'       => 'ثبت درخواست مشتری',
                'short_name' => 'مشتری',
                'url'        => '/fieldservice/customer',
                'icons'      => [['src' => $iconUrl, 'sizes' => '192x192', 'type' => 'image/png']],
            ];
        }

        $shortcuts[] = [
            'name'       => 'پروفایل و مدارک',
            'short_name' => 'پروفایل',
            'url'        => '/user/profile',
            'icons'      => [['src' => $iconUrl, 'sizes' => '192x192', 'type' => 'image/png']],
        ];

        return array_slice($shortcuts, 0, 4);
    }

    /**
     * Ensure the requested PNG icon variant exists on disk and return its absolute path.
     */
    public function getOrGenerateIconPath(string $variant): string
    {
        if (!isset(self::VALID_VARIANTS[$variant])) {
            abort(404);
        }

        $config = $this->getConfig();
        $spec = self::VALID_VARIANTS[$variant];
        $version = $config['icon_version'];

        $relDir = "pwa/{$version}";
        $relFile = "{$relDir}/{$variant}.png";
        $disk = Storage::disk('public');

        if ($disk->exists($relFile)) {
            return $disk->path($relFile);
        }

        $disk->makeDirectory($relDir);
        $absTarget = $disk->path($relFile);

        $this->renderPngIcon(
            $absTarget,
            $spec['size'],
            $spec['padding'],
            $spec['opaque'],
            $spec['theme_bg'],
            $config['logo_path'],
            $config['theme_color'],
            $config['background_color'],
            $config['short_name']
        );

        return $absTarget;
    }

    /**
     * Purge all cached generated PWA icons.
     */
    public function clearGeneratedIcons(): void
    {
        try {
            $disk = Storage::disk('public');
            if ($disk->exists('pwa')) {
                $disk->deleteDirectory('pwa');
            }
        } catch (\Throwable $e) {
            // Ignore cleanup errors
        }
    }

    protected function renderPngIcon(
        string $targetPath,
        int $size,
        float $paddingRatio,
        bool $opaque,
        bool $useThemeBg,
        string $logoRelPath,
        string $themeHex,
        string $bgHex,
        string $shortName
    ): void {
        $canvas = imagecreatetruecolor($size, $size);
        imagealphablending($canvas, true);
        imagesavealpha($canvas, true);

        if ($opaque) {
            [$r, $g, $b] = $this->hexToRgb($useThemeBg ? $themeHex : $bgHex);
            $bgColor = imagecolorallocate($canvas, $r, $g, $b);
            imagefilledrectangle($canvas, 0, 0, $size, $size, $bgColor);
        } else {
            imagealphablending($canvas, false);
            $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
            imagefilledrectangle($canvas, 0, 0, $size, $size, $transparent);
            imagealphablending($canvas, true);
        }

        $srcImage = $this->loadSourceGdImage($logoRelPath);

        if ($srcImage !== null) {
            [$cropX, $cropY, $cropW, $cropH] = $this->detectOpaqueBounds($srcImage);
            $maxBox = (int) round($size * (1 - ($paddingRatio * 2)));

            $scale = min($maxBox / max(1, $cropW), $maxBox / max(1, $cropH));
            $destW = max(1, (int) round($cropW * $scale));
            $destH = max(1, (int) round($cropH * $scale));
            $destX = (int) round(($size - $destW) / 2);
            $destY = (int) round(($size - $destH) / 2);

            if (!$opaque) {
                [$r, $g, $b] = $this->hexToRgb($bgHex);
                $padBg = imagecolorallocate($canvas, $r, $g, $b);
                $this->fillRoundedRect($canvas, 0, 0, $size - 1, $size - 1, (int) round($size * 0.22), $padBg);
            }

            imagecopyresampled($canvas, $srcImage, $destX, $destY, $cropX, $cropY, $destW, $destH, $cropW, $cropH);
            imagedestroy($srcImage);
        } else {
            // Fallback branded badge when no raster logo is set (or logo is SVG)
            [$r, $g, $b] = $this->hexToRgb($themeHex);
            $badgeColor = imagecolorallocate($canvas, $r, $g, $b);
            if ($opaque) {
                imagefilledrectangle($canvas, 0, 0, $size, $size, $badgeColor);
            } else {
                $this->fillRoundedRect($canvas, 0, 0, $size - 1, $size - 1, (int) round($size * 0.22), $badgeColor);
            }

            // Inner geometric emblem (circle + inner dot) so it looks crisp at any size without font dependencies
            $white = imagecolorallocatealpha($canvas, 255, 255, 255, 15);
            $softWhite = imagecolorallocatealpha($canvas, 255, 255, 255, 95);
            $cx = (int) round($size / 2);
            $cy = (int) round($size / 2);
            imagefilledellipse($canvas, $cx, $cy, (int) round($size * 0.56), (int) round($size * 0.56), $softWhite);
            imagefilledellipse($canvas, $cx, $cy, (int) round($size * 0.32), (int) round($size * 0.32), $white);
        }

        imagepng($canvas, $targetPath, 6);
        imagedestroy($canvas);
    }

    protected function loadSourceGdImage(string $logoRelPath): ?\GdImage
    {
        $absPath = $this->resolveLogoAbsolutePath($logoRelPath);
        if (!$absPath || !is_file($absPath) || !is_readable($absPath)) {
            return null;
        }

        $ext = strtolower(pathinfo($absPath, PATHINFO_EXTENSION));
        if ($ext === 'svg') {
            return null;
        }

        $data = @file_get_contents($absPath);
        if ($data === false) {
            return null;
        }

        $img = @imagecreatefromstring($data);
        return ($img instanceof \GdImage) ? $img : null;
    }

    protected function detectOpaqueBounds(\GdImage $img): array
    {
        $w = imagesx($img);
        $h = imagesy($img);
        $minX = $w;
        $minY = $h;
        $maxX = -1;
        $maxY = -1;

        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $rgba = imagecolorat($img, $x, $y);
                $alpha = ($rgba >> 24) & 0x7F;
                if ($alpha < 118) {
                    if ($x < $minX) $minX = $x;
                    if ($y < $minY) $minY = $y;
                    if ($x > $maxX) $maxX = $x;
                    if ($y > $maxY) $maxY = $y;
                }
            }
        }

        if ($maxX < $minX || $maxY < $minY) {
            return [0, 0, $w, $h];
        }

        return [$minX, $minY, ($maxX - $minX) + 1, ($maxY - $minY) + 1];
    }

    protected function fillRoundedRect(\GdImage $img, int $x1, int $y1, int $x2, int $y2, int $radius, int $color): void
    {
        $d = $radius * 2;
        imagefilledrectangle($img, $x1 + $radius, $y1, $x2 - $radius, $y2, $color);
        imagefilledrectangle($img, $x1, $y1 + $radius, $x2, $y2 - $radius, $color);
        imagefilledellipse($img, $x1 + $radius, $y1 + $radius, $d, $d, $color);
        imagefilledellipse($img, $x2 - $radius, $y1 + $radius, $d, $d, $color);
        imagefilledellipse($img, $x1 + $radius, $y2 - $radius, $d, $d, $color);
        imagefilledellipse($img, $x2 - $radius, $y2 - $radius, $d, $d, $color);
    }

    protected function resolveLogoAbsolutePath(string $logoRelPath): ?string
    {
        if ($logoRelPath === '' || str_starts_with($logoRelPath, 'http')) {
            return null;
        }

        $clean = ltrim(str_replace('\\', '/', $logoRelPath), '/');

        if (str_starts_with($clean, 'storage/')) {
            $storageRel = substr($clean, strlen('storage/'));
            $storageAbs = Storage::disk('public')->path($storageRel);
            if (is_file($storageAbs)) {
                return $storageAbs;
            }
        }

        $publicAbs = public_path($clean);
        if (is_file($publicAbs)) {
            return $publicAbs;
        }

        return null;
    }

    protected function computeIconVersion(string $logoRelPath, string $themeColor, string $bgColor): string
    {
        $absPath = $this->resolveLogoAbsolutePath($logoRelPath);
        $mtime = ($absPath && is_file($absPath)) ? (string) filemtime($absPath) : '0';

        return substr(md5('v2|' . $logoRelPath . '|' . $mtime . '|' . $themeColor . '|' . $bgColor), 0, 12);
    }

    /**
     * Compute a lightweight build + PWA config version hash so installed apps
     * automatically refresh when code, assets, or settings change.
     */
    public function getAppBuildVersion(): string
    {
        $config = $this->getConfig();
        $viteManifest = public_path('build/manifest.json');
        $swFile = public_path('sw.js');

        $viteMtime = is_file($viteManifest) ? (string) filemtime($viteManifest) : '0';
        $swMtime = is_file($swFile) ? (string) filemtime($swFile) : '0';

        return substr(md5($config['icon_version'] . '|' . $config['start_url'] . '|' . $viteMtime . '|' . $swMtime), 0, 12);
    }

    protected function sanitizeLocalPath(string $path, string $fallback): string
    {
        $path = trim($path);
        if ($path === '' || str_starts_with($path, '//') || preg_match('/^[a-zA-Z][a-zA-Z0-9+.-]*:/', $path)) {
            return $fallback;
        }

        return '/' . ltrim($path, '/');
    }

    protected function normalizeHexColor(?string $hex, string $fallback): string
    {
        $hex = trim((string) $hex);
        if (preg_match('/^#[0-9a-fA-F]{6}$/', $hex)) {
            return strtolower($hex);
        }

        return $fallback;
    }

    protected function hexToRgb(string $hex): array
    {
        $hex = ltrim($hex, '#');
        if (strlen($hex) !== 6) {
            return [79, 70, 229];
        }

        return [
            hexdec(substr($hex, 0, 2)),
            hexdec(substr($hex, 2, 2)),
            hexdec(substr($hex, 4, 2)),
        ];
    }

    protected function readSettings(): array
    {
        try {
            if (class_exists(Setting::class) && Schema::hasTable('settings')) {
                return Setting::whereIn('key', [
                    'app_name',
                    'app_logo',
                    'pwa_enabled',
                    'pwa_install_prompt_enabled',
                    'pwa_start_url',
                    'pwa_custom_start_url',
                    'pwa_name',
                    'pwa_short_name',
                    'pwa_description',
                    'pwa_theme_color',
                    'pwa_background_color',
                    'pwa_icon',
                ])->pluck('value', 'key')->toArray();
            }
        } catch (\Throwable $e) {
            // Fallback gracefully before migrations or during CLI bootstrap
        }

        return [];
    }

    protected function isModuleActive(string $moduleName): bool
    {
        try {
            return NModule::has($moduleName) && NModule::isEnabled($moduleName);
        } catch (\Throwable $e) {
            return false;
        }
    }
}
