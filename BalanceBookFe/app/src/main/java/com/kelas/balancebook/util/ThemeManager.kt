package com.kelas.balancebook.util

import android.content.Context
import androidx.appcompat.app.AppCompatDelegate

/**
 * Mengelola penerapan mode gelap / terang.
 *
 * ATURAN SUMBER KEBENARAN (penting):
 *  - Tampilan memakai nilai LOKAL (SharedPreferences) supaya toggle langsung
 *    berefek, tetap tersimpan walau app ditutup, dan tidak "balik sendiri"
 *    ketika server lambat / gagal dihubungi.
 *  - Nilai dari server (`user.dark_mode`) hanya dipakai saat user BELUM pernah
 *    memilih sendiri di perangkat ini ([syncFromServer]).
 *  - Perubahan dari toggle dikirim ke server sebagai sinkronisasi latar
 *    belakang; kegagalan sinkron tidak membatalkan pilihan user.
 *
 * Warna untuk kedua mode ada di:
 *   res/values/colors.xml        -> mode terang (default)
 *   res/values-night/colors.xml  -> mode gelap
 */
object ThemeManager {
    private const val PREF_NAME = "balancebook_theme"
    private const val KEY_DARK = "dark_mode"
    private const val KEY_USER_CHOICE = "dark_mode_user_choice"

    private fun prefs(context: Context) =
        context.getSharedPreferences(PREF_NAME, Context.MODE_PRIVATE)

    /** Terapkan tema tersimpan (dipanggil di onCreate setiap Activity). */
    fun applyStoredTheme(context: Context) {
        applyNightMode(isDarkStored(context))
    }

    /**
     * Simpan & terapkan preferensi mode gelap dari pilihan user di perangkat ini.
     */
    fun setAndApply(context: Context, isDark: Boolean) {
        prefs(context).edit()
            .putBoolean(KEY_DARK, isDark)
            .putBoolean(KEY_USER_CHOICE, true)
            .apply()
        applyNightMode(isDark)
    }

    /**
     * Terapkan nilai dari server HANYA bila user belum pernah memilih sendiri.
     * Mencegah tema berubah balik saat server mengembalikan nilai lama.
     */
    fun syncFromServer(context: Context, serverDark: Boolean) {
        if (hasUserChoice(context)) return

        prefs(context).edit().putBoolean(KEY_DARK, serverDark).apply()
        applyNightMode(serverDark)
    }

    /** True bila user sudah pernah menekan toggle mode di perangkat ini. */
    fun hasUserChoice(context: Context): Boolean = prefs(context).getBoolean(KEY_USER_CHOICE, false)

    fun isDarkStored(context: Context): Boolean = prefs(context).getBoolean(KEY_DARK, false)

    private fun applyNightMode(isDark: Boolean) {
        val target = if (isDark) AppCompatDelegate.MODE_NIGHT_YES else AppCompatDelegate.MODE_NIGHT_NO
        if (AppCompatDelegate.getDefaultNightMode() != target) {
            AppCompatDelegate.setDefaultNightMode(target)
        }
    }
}
