package com.kelas.balancebook.util

import android.content.Context

/**
 * Preferensi kunci aplikasi (App Lock) berbasis biometrik.
 *
 * Semua data disimpan LOKAL di perangkat (SharedPreferences):
 *  - Tidak ada foto/ template wajah yang dikirim atau disimpan ke server.
 *  - Verifikasi dilakukan oleh sistem Android (BiometricPrompt), hasilnya hanya
 *    "lolos / tidak", bukan data biometrik.
 *
 * `lastUnlockAt` dipakai agar aplikasi tidak minta verifikasi setiap kali layar
 * berputar / pindah Activity: cukup setelah aplikasi benar-benar ditinggalkan
 * lebih lama dari [GRACE_MS].
 */
object AppLock {
    private const val PREF_NAME = "balancebook_security"
    private const val KEY_ENABLED = "app_lock_enabled"
    private const val KEY_LAST_UNLOCK = "app_lock_last_unlock_at"

    /** Jeda (ms) sebelum aplikasi minta verifikasi lagi setelah ditinggalkan. */
    const val GRACE_MS = 20_000L

    private fun prefs(context: Context) =
        context.getSharedPreferences(PREF_NAME, Context.MODE_PRIVATE)

    fun isEnabled(context: Context): Boolean = prefs(context).getBoolean(KEY_ENABLED, false)

    fun setEnabled(context: Context, enabled: Boolean) {
        prefs(context).edit().putBoolean(KEY_ENABLED, enabled).apply()
        if (enabled) markUnlocked(context)
    }

    /** Catat bahwa user baru saja lolos verifikasi. */
    fun markUnlocked(context: Context) {
        prefs(context).edit().putLong(KEY_LAST_UNLOCK, System.currentTimeMillis()).apply()
    }

    /**
     * True bila aplikasi perlu dikunci sekarang: fitur aktif dan sudah lewat
     * masa tenggang sejak verifikasi terakhir.
     */
    fun shouldLock(context: Context): Boolean {
        if (!isEnabled(context)) return false

        val last = prefs(context).getLong(KEY_LAST_UNLOCK, 0L)
        if (last == 0L) return true

        return System.currentTimeMillis() - last > GRACE_MS
    }
}
