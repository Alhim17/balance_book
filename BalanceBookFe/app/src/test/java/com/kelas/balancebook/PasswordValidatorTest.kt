package com.kelas.balancebook

import com.kelas.balancebook.util.PasswordValidator
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNotNull
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test

class PasswordValidatorTest {

    @Test
    fun `rejects password shorter than 8 characters`() {
        val result = PasswordValidator.evaluate("Ab12345")
        assertFalse(result.hasMinLength)
        assertTrue(result.hasUppercase)
        assertTrue(result.hasDigit)
        assertFalse(result.isValid)
        assertNotNull(result.errorMessage())
    }

    @Test
    fun `rejects password without uppercase letter`() {
        val result = PasswordValidator.evaluate("secret123")
        assertTrue(result.hasMinLength)
        assertFalse(result.hasUppercase)
        assertTrue(result.hasDigit)
        assertFalse(result.isValid)
        assertEquals(
            "Kata sandi harus mengandung minimal 1 huruf kapital (A-Z)",
            result.errorMessage()
        )
    }

    @Test
    fun `rejects password without digit`() {
        val result = PasswordValidator.evaluate("SecretPass")
        assertTrue(result.hasMinLength)
        assertTrue(result.hasUppercase)
        assertFalse(result.hasDigit)
        assertFalse(result.isValid)
        assertEquals(
            "Kata sandi harus mengandung minimal 1 angka (0-9)",
            result.errorMessage()
        )
    }

    @Test
    fun `rejects password without uppercase and digit`() {
        val result = PasswordValidator.evaluate("secretpass")
        assertTrue(result.hasMinLength)
        assertFalse(result.hasUppercase)
        assertFalse(result.hasDigit)
        assertFalse(result.isValid)
        assertEquals(
            "Kata sandi harus mengandung minimal 1 huruf kapital (A-Z) dan 1 angka (0-9)",
            result.errorMessage()
        )
    }

    @Test
    fun `accepts password meeting all criteria`() {
        val result = PasswordValidator.evaluate("Secret123")
        assertTrue(result.hasMinLength)
        assertTrue(result.hasUppercase)
        assertTrue(result.hasDigit)
        assertTrue(result.isValid)
        assertEquals(3, result.satisfiedCount)
        assertNull(result.errorMessage())
    }
}
