package com.kelas.balancebook

import com.kelas.balancebook.util.ApiErrorParser
import okhttp3.MediaType.Companion.toMediaType
import okhttp3.ResponseBody.Companion.toResponseBody
import org.junit.Assert.assertEquals
import org.junit.Assert.assertTrue
import org.junit.Test
import retrofit2.HttpException
import retrofit2.Response
import java.io.IOException

class ApiErrorParserTest {

    @Test
    fun `extracts first validation field error from 422 JSON response`() {
        val body = """
            {
              "message": "The given data was invalid.",
              "errors": {
                "password": ["Kata sandi harus mengandung minimal 1 huruf kapital (A-Z)."]
              }
            }
        """.trimIndent().toResponseBody("application/json".toMediaType())

        val ex = HttpException(Response.error<Any>(422, body))
        assertEquals(
            "Kata sandi harus mengandung minimal 1 huruf kapital (A-Z).",
            ApiErrorParser.parse(ex)
        )
    }

    @Test
    fun `returns friendly connection message for IOException`() {
        val ex = RuntimeException(IOException("Connection refused"))
        assertTrue(ApiErrorParser.isConnectionError(ex))
        assertEquals(ApiErrorParser.CONNECTION_ERROR_MESSAGE, ApiErrorParser.parse(ex))
    }
}

