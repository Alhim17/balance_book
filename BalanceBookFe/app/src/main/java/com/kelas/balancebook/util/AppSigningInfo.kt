package com.kelas.balancebook.util

import android.content.Context
import android.content.pm.PackageManager
import android.os.Build
import android.util.Log
import java.security.MessageDigest

/**
 * Membaca sidik jari sertifikat APK yang SEDANG terpasang.
 *
 * Kenapa penting: Google Sign-In menolak login dengan `code=10 DEVELOPER_ERROR`
 * bila SHA-1 aplikasi belum terdaftar di OAuth client Android. Nilai yang harus
 * didaftarkan adalah nilai APK yang terpasang — bukan nilai tebakan dari
 * `debug.keystore`, karena build release/Play App Signing memakai sertifikat lain.
 */
object AppSigningInfo {
    private const val TAG = "AppSigningInfo"

    /** SHA-1 sertifikat signing, format "AA:BB:...", atau null bila gagal dibaca. */
    fun sha1(context: Context): String? = fingerprint(context, "SHA-1")

    /** SHA-256 sertifikat signing, format "AA:BB:...". */
    fun sha256(context: Context): String? = fingerprint(context, "SHA-256")

    private fun fingerprint(context: Context, algorithm: String): String? {
        return runCatching {
            val pm = context.packageManager
            val packageName = context.packageName

            val signatures = when {
                Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU -> {
                    val info = pm.getPackageInfo(
                        packageName,
                        PackageManager.PackageInfoFlags.of(PackageManager.GET_SIGNING_CERTIFICATES.toLong())
                    )
                    val signingInfo = info.signingInfo
                    if (signingInfo?.hasMultipleSigners() == true) {
                        signingInfo.apkContentsSigners
                    } else {
                        signingInfo?.signingCertificateHistory ?: emptyArray()
                    }
                }
                Build.VERSION.SDK_INT >= Build.VERSION_CODES.P -> {
                    @Suppress("DEPRECATION")
                    val info = pm.getPackageInfo(packageName, PackageManager.GET_SIGNING_CERTIFICATES)
                    val signingInfo = info.signingInfo
                    if (signingInfo?.hasMultipleSigners() == true) {
                        signingInfo.apkContentsSigners
                    } else {
                        signingInfo?.signingCertificateHistory ?: emptyArray()
                    }
                }
                else -> {
                    @Suppress("DEPRECATION")
                    pm.getPackageInfo(packageName, PackageManager.GET_SIGNATURES).signatures ?: emptyArray()
                }
            }

            if (signatures.isEmpty()) return null

            val digest = MessageDigest.getInstance(algorithm)
            val bytes = digest.digest(signatures.first().toByteArray())

            bytes.joinToString(":") { byte -> "%02X".format(byte) }
        }.onFailure {
            Log.w(TAG, "Gagal membaca sidik jari sertifikat ($algorithm)", it)
        }.getOrNull()
    }
}
