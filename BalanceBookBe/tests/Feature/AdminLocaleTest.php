<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Test sementara: memastikan panel admin tampil dalam Bahasa Indonesia.
 */
class AdminLocaleTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_pages_are_in_indonesian(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get('/admin')
            ->assertOk()
            ->assertSee('Selamat datang')
            ->assertSee('Total Pengguna');

        $this->actingAs($admin)
            ->get('/admin/transactions')
            ->assertOk()
            ->assertSee('Tipe')
            ->assertSee('Pengguna')
            ->assertSee('Jumlah');

        $this->actingAs($admin)
            ->get('/admin/users')
            ->assertOk()
            ->assertSee('Alamat Email')
            ->assertSee('Mode Gelap');

        $this->actingAs($admin)
            ->get('/admin/kelola-keuangan')
            ->assertOk()
            ->assertSee('Kelola Keuangan');
    }
}
