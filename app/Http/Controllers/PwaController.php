<?php

namespace App\Http\Controllers;

use App\Services\PwaAssetService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PwaController extends Controller
{
    public function __construct(protected PwaAssetService $pwaService)
    {
    }

    /**
     * Serve dynamic Web App Manifest configured from Settings.
     */
    public function manifest(): JsonResponse
    {
        $config = $this->pwaService->getConfig();
        $v = $config['icon_version'];

        $manifest = [
            'id'               => '/',
            'name'             => $config['name'],
            'short_name'       => $config['short_name'],
            'description'      => $config['description'],
            'lang'             => 'fa',
            'dir'              => 'rtl',
            'start_url'        => '/pwa/launch',
            'scope'            => '/',
            'display'          => 'standalone',
            'display_override' => ['standalone', 'minimal-ui'],
            'orientation'      => 'portrait-primary',
            'theme_color'      => $config['theme_color'],
            'background_color' => $config['background_color'],
            'icons'            => [
                [
                    'src'     => route('pwa.icon', ['variant' => 'icon-192', 'v' => $v], false),
                    'sizes'   => '192x192',
                    'type'    => 'image/png',
                    'purpose' => 'any',
                ],
                [
                    'src'     => route('pwa.icon', ['variant' => 'icon-512', 'v' => $v], false),
                    'sizes'   => '512x512',
                    'type'    => 'image/png',
                    'purpose' => 'any',
                ],
                [
                    'src'     => route('pwa.icon', ['variant' => 'maskable-192', 'v' => $v], false),
                    'sizes'   => '192x192',
                    'type'    => 'image/png',
                    'purpose' => 'maskable',
                ],
                [
                    'src'     => route('pwa.icon', ['variant' => 'maskable-512', 'v' => $v], false),
                    'sizes'   => '512x512',
                    'type'    => 'image/png',
                    'purpose' => 'maskable',
                ],
            ],
            'shortcuts'        => $this->pwaService->getShortcuts($config),
        ];

        return response()->json($manifest, 200, [
            'Content-Type'  => 'application/manifest+json; charset=utf-8',
            'Cache-Control' => 'no-cache, must-revalidate',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * Dynamic launch endpoint used as manifest start_url so installed PWAs
     * follow Settings changes immediately without re-installing.
     */
    public function launch(): RedirectResponse
    {
        $config = $this->pwaService->getConfig();
        $target = $config['start_url'] ?: '/';

        return redirect()->to($target, 302, [
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
        ]);
    }

    /**
     * Serve cached or on-the-fly generated PNG icon for Android / iOS.
     */
    public function icon(string $variant): BinaryFileResponse
    {
        $path = $this->pwaService->getOrGenerateIconPath($variant);

        return response()->file($path, [
            'Content-Type'  => 'image/png',
            'Cache-Control' => 'public, max-age=604800',
        ]);
    }

    /**
     * Dedicated offline fallback page for Service Worker navigation requests.
     */
    public function offline(): View
    {
        $config = $this->pwaService->getConfig();

        return view('pwa.offline', [
            'pwaConfig' => $config,
        ]);
    }

    /**
     * Lightweight uncached version endpoint for automatic updates in installed PWAs.
     */
    public function version(): JsonResponse
    {
        return response()->json([
            'version' => $this->pwaService->getAppBuildVersion(),
        ], 200, [
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
        ]);
    }
}
