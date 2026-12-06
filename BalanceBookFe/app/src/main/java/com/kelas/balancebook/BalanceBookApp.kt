package com.kelas.balancebook

import android.app.Application
import android.util.Log
import kotlinx.coroutines.CancellationException
import java.io.IOException

/**
 * BalanceBookApp
 * --------------
 * Application class yang memasang "crash guard" untuk error koneksi.
 *
 * MASALAH YANG DICEGAH
 * --------------------
 * Semua request API memakai Retrofit + coroutine. Bila server tidak bisa
 * dijangkau (kabel USB dicabut sehingga `adb reverse` hilang, Laravel mati,
 * WiFi pindah jaringan), OkHttp melempar [IOException]. Retrofit melanjutkan
 * (resume) coroutine dengan exception tersebut dari thread internal OkHttp.
 *
 * Bila coroutine-nya sudah tidak aktif lagi (mis. Fragment/Activity sudah
 * di-recreate atau di-destroy saat request masih jalan), exception itu TIDAK
 * sampai ke `runCatching` pemanggil, melainkan dianggap "unhandled" dan
 * diteruskan ke default uncaught exception handler -> proses MATI
 * ("FATAL EXCEPTION ... java.net.ConnectException").
 *
 * Akibatnya aplikasi tertutup sendiri setiap kali koneksi ke server terputus.
 *
 * YANG DILAKUKAN CLASS INI
 * ------------------------
 * Memasang [Thread.setDefaultUncaughtExceptionHandler] yang:
 *  - MENELAN exception yang murni masalah jaringan / pembatalan coroutine
 *    (IOException, ConnectException, SocketTimeoutException, CancellationException).
 *    Ini aman: yang gagal hanya satu request HTTP, bukan logika UI.
 *  - MENERUSKAN exception lain (NullPointerException, IllegalStateException, dll.)
 *    ke handler sebelumnya supaya bug asli tetap terlihat di logcat/crash report.
 */
class BalanceBookApp : Application() {

    override fun onCreate() {
        super.onCreate()
        installNetworkCrashGuard()
    }

    private fun installNetworkCrashGuard() {
        val previousHandler = Thread.getDefaultUncaughtExceptionHandler()
        Log.i(TAG, "Crash guard jaringan aktif")

        Thread.setDefaultUncaughtExceptionHandler { thread, throwable ->            if (isRecoverableNetworkError(throwable)) {
                // Hanya catat, jangan matikan proses.
                Log.w(
                    TAG,
                    "Error koneksi pada thread '${thread.name}' ditangani (app tetap hidup): " +
                        throwable::class.java.simpleName + ": " + throwable.message,
                    throwable,
                )
            } else {
                previousHandler?.uncaughtException(thread, throwable)
            }
        }
    }

    /**
     * True bila seluruh rantai cause hanya berisi error jaringan / pembatalan.
     * Exception lain (mis. NPE yang dibungkus) sengaja dianggap FATAL.
     */
    private fun isRecoverableNetworkError(throwable: Throwable): Boolean {
        var current: Throwable? = throwable
        var sawNetworkError = false
        var depth = 0

        while (current != null && depth < MAX_CAUSE_DEPTH) {
            val className = current::class.java.name
            when {
                current is IOException -> sawNetworkError = true
                current is CancellationException -> sawNetworkError = true
                // Pembungkus internal coroutine (mis. DiagnosticCoroutineContextException).
                className.startsWith("kotlinx.coroutines.") -> Unit
                // Exception lain (NPE, IllegalStateException, ...) = bug asli -> FATAL.
                else -> return false
            }
            current = current.cause?.takeIf { it !== current }
            depth++
        }

        return sawNetworkError
    }

    private companion object {
        const val TAG = "BalanceBookApp"
        const val MAX_CAUSE_DEPTH = 10
    }
}
