package com.kelas.balancebook.util

/**
 * Validasi kata sandi untuk pendaftaran akun baru.
 *
 * Aturan harus selaras 1-to-1 dengan `AuthController::register` di backend:
 *  - Minimal 8 karakter
 *  - Minimal 1 huruf kapital (A-Z)
 *  - Minimal 1 angka (0-9)
 */
object PasswordValidator {

    const val MIN_LENGTH = 8

    data class Evaluation(
        val hasMinLength: Boolean,
        val hasUppercase: Boolean,
        val hasDigit: Boolean,
    ) {
        val isValid: Boolean
            get() = hasMinLength && hasUppercase && hasDigit

        val satisfiedCount: Int
            get() = listOf(hasMinLength, hasUppercase, hasDigit).count { it }

        fun errorMessage(): String? {
            if (isValid) return null
            if (!hasMinLength) return "Kata sandi minimal $MIN_LENGTH karakter"
            if (!hasUppercase && !hasDigit) {
                return "Kata sandi harus mengandung minimal 1 huruf kapital (A-Z) dan 1 angka (0-9)"
            }
            if (!hasUppercase) return "Kata sandi harus mengandung minimal 1 huruf kapital (A-Z)"
            return "Kata sandi harus mengandung minimal 1 angka (0-9)"
        }
    }

    fun evaluate(password: String): Evaluation {
        return Evaluation(
            hasMinLength = password.length >= MIN_LENGTH,
            hasUppercase = password.any { it in 'A'..'Z' },
            hasDigit = password.any { it in '0'..'9' },
        )
    }
}
