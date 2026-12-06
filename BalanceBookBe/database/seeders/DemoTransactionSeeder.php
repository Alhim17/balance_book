<?php

namespace Database\Seeders;

use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Data contoh untuk mencoba halaman /admin/kelola-keuangan.
 * Hapus dengan: php artisan tinker --execute="\App\Models\Transaction::query()->delete();"
 */
class DemoTransactionSeeder extends Seeder
{
    public function run(): void
    {
        $users = User::query()->orderBy('id')->get();

        if ($users->isEmpty()) {
            $this->command?->warn('Belum ada user, lewati DemoTransactionSeeder.');

            return;
        }

        $wallets = Wallet::query()->orderBy('id')->get()->keyBy('name');
        $primary = $users->first();

        $rows = [
            ['Makan Siang', 'Makanan', 'Tunai', 'expense', 45000, 0],
            ['Belanja Bulanan', 'Belanja', 'Bank Utama', 'expense', 425000, 1],
            ['Listrik & Internet', 'Tagihan', 'E-Wallet', 'expense', 310000, 3],
            ['Bensin & Tol', 'Transportasi', 'Tunai', 'expense', 120000, 5],
            ['Gaji Bulanan', 'Gaji', 'Bank Utama', 'income', 8500000, 10],
            ['Proyek Freelance', 'Freelance', 'Bank Utama', 'income', 1750000, 14],
            ['Nonton Bioskop', 'Hiburan', 'E-Wallet', 'expense', 90000, 20],
        ];

        foreach ($rows as $index => [$note, $category, $walletName, $type, $amount, $daysAgo]) {
            Transaction::query()->create([
                'user_id' => $primary->id,
                'wallet_id' => $wallets[$walletName]->id ?? null,
                'type' => $type,
                'category' => $category,
                'note' => $note,
                'amount' => $amount,
                'transaction_date' => Carbon::today()->subDays($daysAgo)->toDateString(),
            ]);
        }

        $this->command?->info(count($rows).' transaksi contoh dibuat.');
    }
}
