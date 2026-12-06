package com.kelas.balancebook.data.local

import android.content.Context

/**
 * Menyimpan override base URL API di SharedPreferences, terpisah dari sesi login.
 *
 * Dipakai untuk mengarahkan app ke backend lain (mis. IP LAN mesin dev,
 * staging, atau emulator 10.0.2.2) tanpa harus rebuild aplikasi.
 *
 * [cached] menahan nilai terakhir di memori supaya [peek] bisa dipakai dari
 * tempat yang tidak punya Context (mis. ApiClient.baseUrl) setelah sekali
 * di-load lewat [load].
 */
object ApiEndpointStore {
    private const val PREF_NAME = "balancebook_api"
    private const val KEY_BASE_URL = "base_url_override"

    @Volatile
    private var cached: String? = null

    private fun prefs(context: Context) =
        context.getSharedPreferences(PREF_NAME, Context.MODE_PRIVATE)

    /** Baca dari disk lalu simpan ke cache memori. Panggil sekali saat app start. */
    fun load(context: Context) {
        cached = prefs(context).getString(KEY_BASE_URL, null)?.takeIf { it.isNotBlank() }
    }

    /** Nilai override terakhir (dari cache memori). null = pakai default BuildConfig. */
    fun peek(): String? = cached

    fun set(context: Context, url: String?) {
        if (url.isNullOrBlank()) {
            clear(context)
        } else {
            cached = url
            prefs(context).edit().putString(KEY_BASE_URL, url).apply()
        }
    }

    fun clear(context: Context) {
        cached = null
        prefs(context).edit().remove(KEY_BASE_URL).apply()
    }
}
