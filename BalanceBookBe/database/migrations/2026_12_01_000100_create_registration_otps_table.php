<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Menyimpan pendaftaran yang BELUM terverifikasi.
 *
 * Selama OTP belum benar, baris di tabel `users` tidak dibuat sama sekali,
 * sehingga email yang sedang didaftarkan tidak "terkunci" oleh pendaftaran
 * yang gagal / ditinggalkan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('registration_otps', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            // Password sudah di-hash sebelum disimpan; plaintext tidak pernah masuk DB.
            $table->string('password');
            // OTP disimpan sebagai hash (Hash::make), bukan plaintext.
            $table->string('code_hash');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->unsignedInteger('resend_count')->default(1);
            $table->timestamp('last_sent_at');
            $table->timestamp('expires_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('registration_otps');
    }
};
