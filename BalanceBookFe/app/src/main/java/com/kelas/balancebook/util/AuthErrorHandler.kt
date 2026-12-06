package com.kelas.balancebook.util

import android.content.Context
import android.content.Intent
import android.widget.Toast
import com.kelas.balancebook.LoginActivity
import com.kelas.balancebook.data.local.SessionManager
import retrofit2.HttpException

/**
 * Menangani error autentikasi dari panggilan API secara terpusat.
 *
 * Bila server membalas HTTP 401 (token tidak valid / sudah di-null), sesi lokal
 * dibersihkan dan user diarahkan kembali ke LoginActivity agar tidak terjebak
 * di layar yang gagal memuat. Untuk error lain, mengembalikan false sehingga
 * pemanggil bisa menampilkan pesan spesifiknya.
 */
object AuthErrorHandler {

    /**
     * @return true bila error adalah 401 dan sudah ditangani (logout + redirect).
     */
    fun handleIfUnauthorized(context: Context, throwable: Throwable): Boolean {
        val isUnauthorized = throwable is HttpException && throwable.code() == 401
        if (!isUnauthorized) return false

        logoutAndRedirect(context)
        return true
    }

    private fun logoutAndRedirect(context: Context) {
        SessionManager.clear(context)

        Toast.makeText(context, "Sesi berakhir, silakan masuk kembali", Toast.LENGTH_LONG).show()

        val intent = Intent(context, LoginActivity::class.java).apply {
            flags = Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_CLEAR_TASK
        }
        context.startActivity(intent)
    }
}
