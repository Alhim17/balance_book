<?php

namespace Database\Seeders;

use App\Models\Wallet;
use Illuminate\Database\Seeder;

class WalletSeeder extends Seeder
{
    public function run(): void
    {
        $wallets = [
            ['name' => 'Bank Utama', 'type' => 'bank', 'color' => '#16a34a'],
            ['name' => 'Tunai', 'type' => 'cash', 'color' => '#f59e0b'],
            ['name' => 'E-Wallet', 'type' => 'e_wallet', 'color' => '#0ea5e9'],
        ];

        foreach ($wallets as $wallet) {
            Wallet::query()->updateOrCreate(
                ['name' => $wallet['name']],
                ['type' => $wallet['type'], 'color' => $wallet['color'], 'is_active' => true],
            );
        }
    }
}
