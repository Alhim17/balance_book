<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;

/**
 * Pendaftaran yang menunggu kode OTP.
 *
 * @property string $name
 * @property string $email
 * @property string $password
 * @property string $code_hash
 * @property int $attempts
 * @property int $resend_count
 * @property \Illuminate\Support\Carbon $last_sent_at
 * @property \Illuminate\Support\Carbon $expires_at
 */
#[Fillable(['name', 'email', 'password', 'code_hash', 'attempts', 'resend_count', 'last_sent_at', 'expires_at'])]
#[Hidden(['password', 'code_hash'])]
class RegistrationOtp extends Model
{
    protected function casts(): array
    {
        return [
            'attempts' => 'integer',
            'resend_count' => 'integer',
            'last_sent_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }
}
