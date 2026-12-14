<?php

namespace Tests\Feature;

use Tests\TestCase;

class StationPwaTest extends TestCase
{
    public function test_the_manifest_has_the_station_identity_and_valid_png_icons(): void
    {
        $manifest = json_decode(file_get_contents(public_path('manifest.webmanifest')), true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame('SeaOil Station Operations', $manifest['name']);
        $this->assertSame('SeaOil', $manifest['short_name']);
        $this->assertSame('/', $manifest['start_url']);
        $this->assertSame('/', $manifest['scope']);
        $this->assertSame('standalone', $manifest['display']);
        $this->assertSame('any', $manifest['orientation']);
        $this->assertSame('#032137', $manifest['theme_color']);
        $this->assertSame('#FFFFFF', $manifest['background_color']);
        $this->assertSame(['192x192', '512x512'], array_column($manifest['icons'], 'sizes'));

        foreach ($manifest['icons'] as $icon) {
            $size = getimagesize(public_path(ltrim($icon['src'], '/')));
            $this->assertSame($icon['sizes'], $size[0].'x'.$size[1]);
            $this->assertSame('image/png', $size['mime']);
        }
    }

    public function test_login_links_to_the_manifest_and_disallows_response_storage(): void
    {
        $login = $this->get(route('login'))->assertOk()
            ->assertSee('rel="manifest" href="'.url('manifest.webmanifest').'"', false)
            ->assertSee('Install SeaOil')
            ->assertSee('Add to Home Screen')
            ->assertSee('data-station-offline', false);

        $this->assertTrue($login->headers->hasCacheControlDirective('no-store'));
        $this->assertTrue($login->headers->hasCacheControlDirective('private'));
    }
}
