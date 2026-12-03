<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

class FontAssetsTest extends TestCase
{
    public function test_font_partial_uses_the_compiled_font_manifest_asset(): void
    {
        $manifest = json_decode(
            file_get_contents(public_path('build/fonts-manifest.json')),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );
        $fontAsset = $manifest['style']['file'];
        $html = Blade::render("@include('partials.font-assets')");

        $this->assertIsString($fontAsset);
        $this->assertStringContainsString('href="'.asset('build/'.$fontAsset).'"', $html);
        $this->assertStringNotContainsString('glob(', file_get_contents(resource_path('views/partials/font-assets.blade.php')));
    }
}
