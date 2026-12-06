<?php

namespace App\Filament\Resources\Transactions\Schemas;

use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class TransactionForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(['default' => 1, 'md' => 2])
            ->components([
                Select::make('user_id')
                    ->label('Pengguna')
                    ->relationship('user', 'name')
                    ->searchable()
                    ->preload()
                    ->required(),
                Select::make('type')
                    ->label('Tipe')
                    ->options(['income' => 'Pemasukan', 'expense' => 'Pengeluaran'])
                    ->required(),
                Select::make('wallet_id')
                    ->label('Dompet')
                    ->relationship('wallet', 'name')
                    ->searchable()
                    ->preload()
                    ->native(false),
                Select::make('category')
                    ->label('Kategori')
                    ->options([
                        'Salary' => 'Gaji',
                        'Freelance' => 'Pekerjaan Lepas',
                        'Investment' => 'Investasi',
                        'Bills & Utilities' => 'Tagihan & Utilitas',
                        'Food & Dining' => 'Makanan & Minuman',
                        'Transportation' => 'Transportasi',
                        'Shopping' => 'Belanja',
                        'Entertainment' => 'Hiburan',
                        'Health' => 'Kesehatan',
                        'Education' => 'Pendidikan',
                        'Other' => 'Lainnya',
                        'Makanan' => 'Makanan',
                        'Belanja' => 'Belanja',
                        'Tagihan' => 'Tagihan',
                        'Transportasi' => 'Transportasi',
                        'Hiburan' => 'Hiburan',
                        'Kesehatan' => 'Kesehatan',
                        'Pendidikan' => 'Pendidikan',
                        'Gaji' => 'Gaji',
                        'Uang Saku' => 'Uang Saku',
                        'Investasi' => 'Investasi',
                        'Bonus' => 'Bonus',
                        'Hadiah' => 'Hadiah',
                        'Lainnya' => 'Lainnya',
                    ])
                    ->searchable()
                    ->native(false)
                    ->required(),
                Textarea::make('note')
                    ->label('Catatan')
                    ->columnSpanFull(),
                TextInput::make('amount')
                    ->label('Jumlah')
                    ->required()
                    ->numeric()
                    ->prefix('Rp')
                    ->minValue(1),
                DatePicker::make('transaction_date')
                    ->label('Tanggal Transaksi')
                    ->maxDate(now())
                    ->required(),
            ]);
    }
}
