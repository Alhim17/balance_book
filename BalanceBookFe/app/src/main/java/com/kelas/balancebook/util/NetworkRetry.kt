package com.kelas.balancebook.util

import kotlinx.coroutines.delay
import java.io.IOException

/**
 * Menjalankan panggilan jaringan dengan satu percobaan ulang bila gagal karena
 * masalah koneksi ([IOException]).
 *
 * Kenapa perlu di lingkungan dev: `adb reverse tcp:8000` kadang menutup
 * koneksi PERTAMA setelah aplikasi di-restart (`java.net.SocketException:
 * Socket closed`). Tanpa retry, perubahan kecil seperti toggle mode gelap bisa
 * gagal tersimpan ke server padahal jaringannya normal sedetik kemudian.
 */
suspend fun <T> retryOnNetworkError(
    attempts: Int = 2,
    delayMs: Long = 400L,
    block: suspend () -> T
): Result<T> {
    var lastError: Throwable? = null

    repeat(attempts.coerceAtLeast(1)) { index ->
        val result = runCatching { block() }
        if (result.isSuccess) return result

        lastError = result.exceptionOrNull()
        val isNetworkProblem = generateSequence(lastError) { it.cause }
            .any { it is IOException }

        // Hanya ulangi untuk masalah koneksi; error lain (401/422) langsung dikembalikan.
        if (!isNetworkProblem || index == attempts - 1) return result

        delay(delayMs)
    }

    return Result.failure(lastError ?: IllegalStateException("Gagal memanggil server"))
}
