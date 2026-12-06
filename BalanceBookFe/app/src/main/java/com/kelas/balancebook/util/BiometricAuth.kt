package com.kelas.balancebook.util

import android.content.Context
import androidx.biometric.BiometricManager
import androidx.biometric.BiometricManager.Authenticators.BIOMETRIC_WEAK
import androidx.biometric.BiometricManager.Authenticators.DEVICE_CREDENTIAL
import androidx.biometric.BiometricPrompt
import androidx.core.content.ContextCompat
import androidx.fragment.app.FragmentActivity

/**
 * Pembungkus tipis BiometricPrompt (wajah / sidik jari) milik sistem Android.
 *
 * KENAPA MEMAKAI INI
 * ------------------
 * - Wajah/sidik jari diproses di secure hardware perangkat (TEE), aplikasi
 *   hanya menerima hasil "berhasil / gagal".
 * - Tidak ada izin kamera dan tidak ada gambar wajah yang disimpan atau
 *   dikirim ke server, sehingga aman dari sisi privasi (data biometrik tidak
 *   pernah keluar dari HP).
 *
 * CATATAN KOMBINASI AUTENTIKATOR
 * ------------------------------
 * `BIOMETRIC_WEAK` dipakai (bukan STRONG) supaya verifikasi wajah yang
 * klasifikasinya "weak" (umum di banyak HP, termasuk perangkat Xiaomi/Infinix)
 * tetap bisa dipakai. `DEVICE_CREDENTIAL` ditambahkan sebagai jalan keluar bila
 * sensor gagal, dan kombinasi ini didukung sejak Android 9 sampai terbaru.
 */
object BiometricAuth {

    /** Hasil pemeriksaan kesiapan biometrik di perangkat. */
    enum class Availability {
        READY,
        NO_HARDWARE,
        NOT_ENROLLED,
        UNAVAILABLE,
    }

    private const val ALLOWED_AUTHENTICATORS = BIOMETRIC_WEAK or DEVICE_CREDENTIAL

    fun availability(context: Context): Availability {
        return when (BiometricManager.from(context).canAuthenticate(ALLOWED_AUTHENTICATORS)) {
            BiometricManager.BIOMETRIC_SUCCESS -> Availability.READY
            BiometricManager.BIOMETRIC_ERROR_NO_HARDWARE,
            BiometricManager.BIOMETRIC_ERROR_HW_UNAVAILABLE -> Availability.NO_HARDWARE
            BiometricManager.BIOMETRIC_ERROR_NONE_ENROLLED -> Availability.NOT_ENROLLED
            else -> Availability.UNAVAILABLE
        }
    }

    /** Pesan alasan bila biometrik belum bisa dipakai (untuk toast di UI). */
    fun unavailableMessage(context: Context): String {
        val canFace = BiometricManager.from(context)
            .canAuthenticate(BIOMETRIC_WEAK) == BiometricManager.BIOMETRIC_SUCCESS

        return when (availability(context)) {
            Availability.READY -> ""
            Availability.NOT_ENROLLED ->
                "Belum ada wajah/sidik jari terdaftar. Daftarkan dulu di Setelan HP > Keamanan."
            Availability.NO_HARDWARE -> "Perangkat ini tidak memiliki sensor biometrik."
            Availability.UNAVAILABLE -> if (canFace) {
                "Sensor biometrik sedang tidak tersedia. Coba lagi nanti."
            } else {
                "Verifikasi wajah/sidik jari tidak tersedia di perangkat ini."
            }
        }
    }

    private fun promptInfo(title: String, subtitle: String): BiometricPrompt.PromptInfo {
        return BiometricPrompt.PromptInfo.Builder()
            .setTitle(title)
            .setSubtitle(subtitle)
            // Dengan DEVICE_CREDENTIAL kita TIDAK boleh memasang tombol negatif.
            .setAllowedAuthenticators(ALLOWED_AUTHENTICATORS)
            .setConfirmationRequired(false)
            .build()
    }

    /**
     * Tampilkan dialog verifikasi.
     *
     * @param onSuccess dipanggil saat verifikasi berhasil; `usedBiometric` false
     *   berarti user memakai PIN/pola/password perangkat (fallback).
     */
    fun authenticate(
        activity: FragmentActivity,
        title: String,
        subtitle: String,
        onSuccess: (usedBiometric: Boolean) -> Unit,
        onError: (message: String) -> Unit,
    ) {
        val executor = ContextCompat.getMainExecutor(activity)

        val prompt = BiometricPrompt(
            activity,
            executor,
            object : BiometricPrompt.AuthenticationCallback() {
                override fun onAuthenticationSucceeded(result: BiometricPrompt.AuthenticationResult) {
                    val usedBiometric = result.authenticationType ==
                        BiometricPrompt.AUTHENTICATION_RESULT_TYPE_BIOMETRIC
                    onSuccess(usedBiometric)
                }

                override fun onAuthenticationError(errorCode: Int, errString: CharSequence) {
                    if (errorCode == BiometricPrompt.ERROR_NEGATIVE_BUTTON ||
                        errorCode == BiometricPrompt.ERROR_USER_CANCELED ||
                        errorCode == BiometricPrompt.ERROR_CANCELED
                    ) {
                        onError("Verifikasi dibatalkan")
                    } else {
                        onError(errString.toString())
                    }
                }
            },
        )

        prompt.authenticate(promptInfo(title, subtitle))
    }
}
