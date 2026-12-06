package com.kelas.balancebook.util

import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.SupervisorJob

/**
 * Scope coroutine yang hidup selama proses aplikasi.
 *
 * Dipakai untuk pekerjaan "fire and forget" yang TIDAK boleh ikut mati saat
 * Activity/Fragment di-recreate — contohnya sinkronisasi preferensi tema ke
 * server: mengganti mode gelap memicu recreate Activity, sehingga
 * `lifecycleScope` milik layar langsung dibatalkan.
 */
object AppScope {
    val scope: CoroutineScope = CoroutineScope(SupervisorJob() + Dispatchers.IO)
}
