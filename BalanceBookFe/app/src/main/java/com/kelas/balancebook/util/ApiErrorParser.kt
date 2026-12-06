package com.kelas.balancebook.util

import com.google.gson.JsonParser
import retrofit2.HttpException

/**
 * Mengubah error dari API menjadi pesan yang ramah pengguna (Indonesia).
 *
 * Backend Laravel mengembalikan:
 *  - 422 dengan `{ message, errors: { field: [msg, ...] } }`
 *  - 401 dengan `{ message }`
 *
 * Sebelumnya UI menampilkan `it.message` mentah (mis. "HTTP 422 ...").
 */
object ApiErrorParser {

    /** True bila kegagalan berasal dari koneksi (server mati, kabel USB lepas, tidak ada jaringan). */
    fun isConnectionError(throwable: Throwable): Boolean {
        var current: Throwable? = throwable
        var depth = 0
        while (current != null && depth < 10) {
            if (current is java.io.IOException) return true
            current = current.cause?.takeIf { it !== current }
            depth++
        }
        return false
    }

    /** Pesan untuk kegagalan koneksi: dipakai UI agar user tahu server harus dihidupkan. */
    const val CONNECTION_ERROR_MESSAGE =
        "Tidak bisa terhubung ke server. Pastikan server Laravel hidup dan adb reverse aktif."

    fun parse(throwable: Throwable): String {
        // Semua layar (login, riwayat, laporan, tambah transaksi, pengaturan)
        // memakai parser ini, jadi pesan "server tidak terjangkau" konsisten.
        if (isConnectionError(throwable)) return CONNECTION_ERROR_MESSAGE

        if (throwable is HttpException) {
            val body = runCatching { throwable.response()?.errorBody()?.string() }.getOrNull()
            val parsed = body?.let { extractMessage(it) }
            if (!parsed.isNullOrBlank()) return parsed

            return when (throwable.code()) {
                401 -> "Email atau kata sandi salah"
                422 -> "Data tidak valid, periksa kembali isian Anda"
                404 -> "Data tidak ditemukan"
                in 500..599 -> "Terjadi kesalahan pada server, coba lagi nanti"
                else -> "Terjadi kesalahan (${throwable.code()})"
            }
        }

        return throwable.message ?: "Terjadi kesalahan, silakan coba lagi"
    }

    /** Ambil field error pertama bila ada (lebih spesifik daripada `message` umum). */
    private fun extractMessage(rawBody: String): String? {
        return runCatching {
            val json = JsonParser.parseString(rawBody).asJsonObject

            val errors = json.getAsJsonObject("errors")
            if (errors != null && errors.size() > 0) {
                val firstMsg = errors.entrySet().firstOrNull()
                    ?.value?.asJsonArray?.firstOrNull()?.asString
                if (!firstMsg.isNullOrBlank()) return@runCatching firstMsg
            }

            json.get("message")?.takeIf { !it.isJsonNull }?.asString?.takeIf { it.isNotBlank() }
        }.getOrNull()
    }
}
