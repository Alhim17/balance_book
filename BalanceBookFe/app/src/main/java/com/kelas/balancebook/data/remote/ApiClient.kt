package com.kelas.balancebook.data.remote

import android.content.Context
import android.util.Log
import com.kelas.balancebook.BuildConfig
import com.kelas.balancebook.data.local.SessionManager
import com.kelas.balancebook.data.local.ApiEndpointStore
import okhttp3.Interceptor
import okhttp3.OkHttpClient
import okhttp3.logging.HttpLoggingInterceptor
import retrofit2.Retrofit
import retrofit2.converter.gson.GsonConverterFactory
import java.util.concurrent.TimeUnit

/**
 * ApiClient
 * ---------
 * Retrofit singleton untuk BalanceBook backend (Laravel).
 *
 * Cara kerja base URL (berurutan, yang pertama menang):
 *
 *  1. OVERRIDE RUNTIME — [ApiEndpointStore] (SharedPreferences). Berguna untuk
 *     menguji cepat ke IP LAN / host lain tanpa rebuild. Bisa di-set lewat
 *     [ApiClient.setBaseUrlOverride].
 *
 *  2. DEFAULT BUILD — BuildConfig.API_BASE_URL:
 *       - build "debug"   -> http://localhost:8000/api/
 *                           (dipakai bersama `adb reverse tcp:8000 tcp:8000`
 *                            sehingga HP fisik menjangkau Laravel di mesin dev
 *                            lewat kabel USB, tanpa perlu WiFi/LAN).
 *       - build "release" -> URL produksi (lihat app/build.gradle.kts).
 *
 * CATATAN LARAVEL
 * ---------------
 * Pastikan server dev bind ke semua interface supaya adb reverse & IP LAN
 * dua-duanya jalan:
 *     php artisan serve --host=0.0.0.0 --port=8000
 * (default `php artisan serve` hanya bind 127.0.0.1, adb reverse tetap
 *  berfungsi karena adb mem-proxy dari sisi HP, tapi binding 0.0.0.0
 *  membuat IP LAN juga bisa dipakai sebagai fallback.)
 */
object ApiClient {
    private const val TAG = "ApiClient"

    // Singleton: dibangun sekali per base URL, bukan tiap panggilan service().
    @Volatile
    private var retrofit: Retrofit? = null

    @Volatile
    private var retrofitBaseUrl: String? = null

    /** Base URL efektif saat ini (untuk ditampilkan di layar Settings/debug). */
    val baseUrl: String
        get() = ApiEndpointStore.peek() ?: BuildConfig.API_BASE_URL

    /** Panggil sekali saat app start agar override dari disk ter-load ke memori. */
    fun init(context: Context) {
        ApiEndpointStore.load(context)
        Log.i(TAG, "Retrofit base URL = ${baseUrl}")
    }

    /** Simpan override base URL saat runtime. Kirim null untuk kembali ke default build. */
    fun setBaseUrlOverride(context: Context, url: String?) {
        ApiEndpointStore.set(context, url?.let { normalizeBaseUrl(it) })
        // Base URL berubah -> buang instance lama agar dibangun ulang.
        retrofit = null
        retrofitBaseUrl = null
    }

    fun clearBaseUrlOverride(context: Context) {
        ApiEndpointStore.clear(context)
        retrofit = null
        retrofitBaseUrl = null
    }

    fun service(context: Context): BalanceBookApi = getRetrofit(context).create(BalanceBookApi::class.java)

    /** Bangun ulang hanya bila base URL berubah; jika sama, pakai instance yang ada. */
    private fun getRetrofit(context: Context): Retrofit {
        val currentBaseUrl = baseUrl
        val cached = retrofit

        if (cached != null && retrofitBaseUrl == currentBaseUrl) {
            return cached
        }

        return synchronized(this) {
            val recheck = retrofit
            if (recheck != null && retrofitBaseUrl == currentBaseUrl) {
                return@synchronized recheck
            }
            buildRetrofit(context, currentBaseUrl).also { built ->
                retrofit = built
                retrofitBaseUrl = currentBaseUrl
            }
        }
    }

    private fun buildRetrofit(context: Context, baseUrl: String): Retrofit {
        Log.i(TAG, "Building Retrofit for base URL = $baseUrl")

        val authInterceptor = Interceptor { chain ->
            val builder = chain.request().newBuilder()
                .addHeader("Accept", "application/json")
            SessionManager.getToken(context)?.let { token ->
                if (token.isNotBlank()) {
                    builder.addHeader("Authorization", "Bearer $token")
                }
            }
            chain.proceed(builder.build())
        }

        val logging = HttpLoggingInterceptor().apply {
            level = if (BuildConfig.DEBUG) {
                // HEADERS, bukan BODY: BODY akan mencetak header Authorization (token).
                HttpLoggingInterceptor.Level.HEADERS
            } else {
                HttpLoggingInterceptor.Level.NONE
            }
        }

        val client = OkHttpClient.Builder()
            .addInterceptor(authInterceptor)
            .addInterceptor(logging)
            // Timeout longgar: server dev mengirim email OTP lewat SMTP Gmail
            // (bisa 2-5 detik) sehingga request bisa lebih lama dari 30 detik.
            .connectTimeout(60, TimeUnit.SECONDS)
            .readTimeout(60, TimeUnit.SECONDS)
            .writeTimeout(60, TimeUnit.SECONDS)
            .build()

        return Retrofit.Builder()
            .baseUrl(baseUrl)
            .addConverterFactory(GsonConverterFactory.create())
            .client(client)
            .build()
    }

    /** Pastikan URL valid & berakhir dengan "/" agar Retrofit tidak melempar IllegalArgumentException. */
    private fun normalizeBaseUrl(url: String): String {
        val trimmed = url.trim()
        require(trimmed.startsWith("http://") || trimmed.startsWith("https://")) {
            "Base URL harus diawali http:// atau https://"
        }
        return if (trimmed.endsWith("/")) trimmed else "$trimmed/"
    }
}
