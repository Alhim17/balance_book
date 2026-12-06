<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_show_returns_currency_and_dark_mode(): void
    {
        $auth = $this->actingAsApiUser();

        $this->getJson('/api/settings', $auth['headers'])
            ->assertOk()
            ->assertJsonStructure(['settings' => ['currency', 'dark_mode']])
            ->assertJsonPath('settings.currency', 'IDR');
    }

    public function test_update_dark_mode(): void
    {
        $auth = $this->actingAsApiUser();

        $this->patchJson('/api/settings', ['dark_mode' => true], $auth['headers'])
            ->assertOk()
            ->assertJsonPath('user.dark_mode', true);

        $this->assertTrue($auth['user']->fresh()->dark_mode);
    }

    public function test_update_with_empty_name_is_ignored_not_500(): void
    {
        $auth = $this->actingAsApiUser();
        $originalName = $auth['user']->name;

        // Laravel ConvertEmptyStringsToNull mengubah "" -> null; keduanya diabaikan.
        $this->patchJson('/api/settings', ['name' => ''], $auth['headers'])->assertOk();

        $this->assertSame($originalName, $auth['user']->fresh()->name);
    }

    public function test_update_with_null_name_does_not_500(): void
    {
        $auth = $this->actingAsApiUser();
        $originalName = $auth['user']->name;

        $this->patchJson('/api/settings', ['name' => null], $auth['headers'])->assertOk();

        $this->assertSame($originalName, $auth['user']->fresh()->name);
    }

    public function test_update_rejects_non_idr_currency(): void
    {
        $auth = $this->actingAsApiUser();

        $this->patchJson('/api/settings', ['currency' => 'USD'], $auth['headers'])->assertStatus(422);
    }

    public function test_update_accepts_idr_currency(): void
    {
        $auth = $this->actingAsApiUser();

        $this->patchJson('/api/settings', ['currency' => 'IDR'], $auth['headers'])
            ->assertOk()
            ->assertJsonPath('user.currency', 'IDR');
    }

    public function test_update_trims_name(): void
    {
        $auth = $this->actingAsApiUser();

        $this->patchJson('/api/settings', ['name' => '  Andi  '], $auth['headers'])
            ->assertOk()
            ->assertJsonPath('user.name', 'Andi');
    }
}
