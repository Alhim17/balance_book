package com.kelas.balancebook

import com.kelas.balancebook.util.CurrencyUtils
import org.junit.Assert.assertEquals
import org.junit.Assert.assertNull
import org.junit.Test

class CurrencyUtilsTest {

    @Test
    fun `format preserves decimals when non-zero and omits for whole numbers`() {
        assertEquals("Rp 15.000", CurrencyUtils.format(15000.0, "IDR"))
        assertEquals("Rp 15.000,75", CurrencyUtils.format(15000.75, "IDR"))
        assertEquals("Rp 0", CurrencyUtils.format(0.0, null))
    }

    @Test
    fun `parseAmount handles Indonesian thousands and decimals`() {
        assertEquals(1500000.0, CurrencyUtils.parseAmount("1.500.000")!!, 0.001)
        assertEquals(1500.5, CurrencyUtils.parseAmount("1.500,50")!!, 0.001)
        assertEquals(1.5, CurrencyUtils.parseAmount("1,5")!!, 0.001)
        assertNull(CurrencyUtils.parseAmount(""))
        assertNull(CurrencyUtils.parseAmount("abc"))
    }
}

