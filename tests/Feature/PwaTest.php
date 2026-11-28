<?php

declare(strict_types=1);

/**
 * @return array<string, mixed>
 */
function pwaManifest(): array
{
    $path = public_path('manifest.webmanifest');

    expect($path)->toBeFile();

    $manifest = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

    expect($manifest)->toBeArray();

    return $manifest;
}

test('the web app manifest declares the required install fields', function () {
    $manifest = pwaManifest();

    expect($manifest)
        ->toHaveKeys(['name', 'short_name', 'start_url', 'scope', 'display', 'icons', 'theme_color'])
        ->and($manifest['name'])->toBeString()->not->toBeEmpty()
        ->and($manifest['short_name'])->toBeString()->not->toBeEmpty()
        ->and($manifest['start_url'])->toBeString()->toStartWith('/')
        ->and($manifest['display'])->toBe('standalone');
});

test('every icon declared in the manifest exists at its stated size', function () {
    $manifest = pwaManifest();

    expect($manifest['icons'])->toBeArray()->not->toBeEmpty();

    foreach ($manifest['icons'] as $icon) {
        $relativePath = ltrim((string) $icon['src'], '/');
        $file = public_path($relativePath);

        expect($file)->toBeFile();

        [$width, $height] = getimagesize($file);

        expect("{$width}x{$height}")->toBe($icon['sizes']);
    }

    $purposes = array_column($manifest['icons'], 'purpose');

    expect($purposes)->toContain('maskable');
});

test('the service worker registration is wired into the application entrypoint', function () {
    $entrypoint = (string) file_get_contents(resource_path('js/app.tsx'));

    expect($entrypoint)
        ->toContain("from '@/pwa'")
        ->toContain('registerServiceWorker(')
        ->toContain('registerInstallPrompt(')
        ->toContain('registerPushResubscribe(');
});

test('the service worker precaches the offline fallback and only caches public static assets', function () {
    $worker = (string) file_get_contents(public_path('sw.js'));

    expect($worker)
        ->toContain("'/offline.html'")
        ->toContain('networkFirstNavigation')
        ->toContain("const VERSION = 'athrift-v2'")
        ->toContain("addEventListener('push'")
        ->toContain("addEventListener('notificationclick'")
        ->toContain("addEventListener('pushsubscriptionchange'")
        ->and(preg_match('/const STATIC_PATH_PREFIXES = \[(.*?)\];/s', $worker, $matches))->toBe(1)
        ->and($matches[1])->not->toContain('portal')
        ->and($matches[1])->not->toContain('admin')
        // Exactly one write to the cache: the revalidated static asset path.
        ->and(substr_count($worker, 'cache.put('))->toBe(1);
});

test('the app shell links the manifest and sets installable meta tags', function () {
    $response = $this->get('/');

    $response->assertOk()
        ->assertSee('rel="manifest" href="/manifest.webmanifest"', false)
        ->assertSee('name="theme-color"', false)
        ->assertSee('name="apple-mobile-web-app-capable"', false)
        ->assertSee('viewport-fit=cover', false);
});

test('the offline fallback page is served from the public directory', function () {
    $path = public_path('offline.html');

    expect($path)->toBeFile()
        ->and((string) file_get_contents($path))
        ->toContain('You are offline')
        ->toContain('window.location.reload()');
});
