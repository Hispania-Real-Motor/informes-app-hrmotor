@php
    $fontAssetHref = null;
    $fontManifestPath = public_path('build/fonts-manifest.json');

    if (is_file($fontManifestPath)) {
        try {
            $fontManifestContents = file_get_contents($fontManifestPath);
            $fontManifest = is_string($fontManifestContents)
                ? json_decode($fontManifestContents, true, 512, JSON_THROW_ON_ERROR)
                : null;
            $fontAsset = is_array($fontManifest) ? ($fontManifest['style']['file'] ?? null) : null;

            if (is_string($fontAsset)
                && preg_match('/\Aassets\/fonts-[A-Za-z0-9_-]+\.css\z/D', $fontAsset) === 1
                && is_file(public_path('build/' . $fontAsset))) {
                $fontAssetHref = asset('build/' . $fontAsset);
            }
        } catch (\Throwable) {
            $fontAssetHref = null;
        }
    }
@endphp

@if ($fontAssetHref)
    <link rel="stylesheet" href="{{ $fontAssetHref }}">
@endif
