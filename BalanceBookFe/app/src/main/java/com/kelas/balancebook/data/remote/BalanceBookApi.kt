package com.kelas.balancebook.data.remote

import okhttp3.ResponseBody
import retrofit2.Response
import retrofit2.http.Body
import retrofit2.http.DELETE
import retrofit2.http.GET
import retrofit2.http.PATCH
import retrofit2.http.POST
import retrofit2.http.PUT
import retrofit2.http.Path
import retrofit2.http.Query
import retrofit2.http.QueryMap

interface BalanceBookApi {
    /** Langkah 1 daftar: kirim kode OTP ke email (akun belum dibuat). */
    @POST("register")
    suspend fun requestRegistrationOtp(@Body request: RegisterRequest): OtpRequestResponse

    /** Langkah 2 daftar: verifikasi kode; sukses = akun dibuat + token terbit. */
    @POST("register/verify")
    suspend fun verifyRegistrationOtp(@Body request: VerifyOtpRequest): AuthResponse

    @POST("login")
    suspend fun login(@Body request: LoginRequest): AuthResponse

    @POST("google-login")
    suspend fun googleLogin(@Body request: GoogleLoginRequest): AuthResponse

    @GET("me")
    suspend fun me(): MeResponse

    @POST("logout")
    suspend fun logout(): MessageResponse

    @GET("dashboard/summary")
    suspend fun dashboardSummary(): DashboardSummaryResponse

    @GET("reports/overview")
    suspend fun reportOverview(@Query("period") period: String): ReportResponse

    @GET("transactions")
    suspend fun transactions(@QueryMap options: Map<String, String>): TransactionListResponse

    @GET("transactions/recent")
    suspend fun recentTransactions(@Query("limit") limit: Int = 5): TransactionListResponse

    @GET("transactions/{id}")
    suspend fun transaction(@Path("id") id: Long): TransactionResponse

    @POST("transactions")
    suspend fun createTransaction(@Body request: CreateTransactionRequest): CreateTransactionResponse

    @PUT("transactions/{id}")
    suspend fun updateTransaction(@Path("id") id: Long, @Body request: CreateTransactionRequest): CreateTransactionResponse

    @DELETE("transactions/{id}")
    suspend fun deleteTransaction(@Path("id") id: Long): MessageResponse

    @GET("settings")
    suspend fun settings(): SettingsResponse

    @PATCH("settings")
    suspend fun updateSettings(@Body request: UpdateSettingsRequest): UpdateSettingsResponse

    @GET("export/csv")
    suspend fun exportCsv(): Response<ResponseBody>
}
