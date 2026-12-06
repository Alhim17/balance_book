package com.kelas.balancebook.util

import java.text.NumberFormat
import java.util.Locale

object CurrencyUtils {
    // Aplikasi dikunci ke IDR (keputusan produk). Parameter currencyCode dipertahankan
    // agar signature pemanggil tidak berubah, tetapi selalu diformat sebagai Rupiah.
    fun format(amount: Double, @Suppress("UNUSED_PARAMETER") currencyCode: String?): String {
        val formatter = NumberFormat.getInstance(Locale.forLanguageTag("id-ID"))
        return "Rp ${formatter.format(amount.toLong())}"
    }

    fun formatIdr(amount: Double): String {
        return format(amount, "IDR")
    }

    /**
     * Mengurai input nominal yang diketik user menjadi Double dengan aman,
     * mendukung format Indonesia (ribuan ".", desimal ",") maupun Inggris
     * (ribuan ",", desimal ".").
     *
     * Aturan penentuan desimal (menghindari salah tafsir ribuan):
     *  - Ambil pemisah (titik/koma) terakhir. Ia dianggap pemisah DESIMAL
     *    hanya bila diikuti 1-2 digit (mis. "1,5" / "1.50"); jika diikuti
     *    tepat 3 digit (mis. "1.500") ia adalah pemisah RIBUAN.
     *  - Jika tidak ada desimal, seluruh pemisah dibuang sebagai ribuan.
     *
     * Contoh: "1.500.000" -> 1500000.0, "1,5" -> 1.5, "1.500,50" -> 1500.5.
     * Kembalikan null bila tidak ada angka valid.
     */
    fun parseAmount(input: String?): Double? {
        val raw = input?.trim().orEmpty()
        if (raw.isEmpty()) return null

        // Sisakan hanya digit, titik, koma, minus.
        val cleaned = raw.filter { it.isDigit() || it == '.' || it == ',' || it == '-' }
        if (cleaned.none { it.isDigit() }) return null

        val lastDot = cleaned.lastIndexOf('.')
        val lastComma = cleaned.lastIndexOf(',')
        val decimalPos = maxOf(lastDot, lastComma)

        val normalized: String
        if (decimalPos < 0) {
            normalized = cleaned.filter { it.isDigit() || it == '-' }
        } else {
            val digitsAfter = cleaned.substring(decimalPos + 1).count { it.isDigit() }
            // 1-2 digit setelah pemisah terakhir => desimal; selain itu ribuan.
            val isDecimal = digitsAfter in 1..2
            if (isDecimal) {
                val intPart = cleaned.substring(0, decimalPos).filter { it.isDigit() || it == '-' }
                val fracPart = cleaned.substring(decimalPos + 1).filter { it.isDigit() }
                normalized = "$intPart.$fracPart"
            } else {
                normalized = cleaned.filter { it.isDigit() || it == '-' }
            }
        }

        return normalized.toDoubleOrNull()
    }
}
