package com.kelas.balancebook

import android.content.ClipData
import android.content.ClipboardManager
import android.content.Context
import android.content.Intent
import android.net.Uri
import android.os.Bundle
import android.util.Log
import android.widget.Toast
import androidx.activity.result.contract.ActivityResultContracts
import androidx.appcompat.app.AppCompatActivity
import androidx.core.widget.doAfterTextChanged
import androidx.lifecycle.lifecycleScope
import com.google.android.gms.auth.api.signin.GoogleSignIn
import com.google.android.gms.auth.api.signin.GoogleSignInClient
import com.google.android.gms.auth.api.signin.GoogleSignInOptions
import com.google.android.gms.auth.api.signin.GoogleSignInStatusCodes
import com.google.android.gms.common.api.ApiException
import com.google.android.material.dialog.MaterialAlertDialogBuilder
import com.google.firebase.auth.FirebaseAuth
import com.google.firebase.auth.GoogleAuthProvider
import com.kelas.balancebook.data.local.SessionManager
import com.kelas.balancebook.data.remote.ApiClient
import com.kelas.balancebook.data.remote.GoogleLoginRequest
import com.kelas.balancebook.data.remote.LoginRequest
import com.kelas.balancebook.databinding.ActivityLoginBinding
import com.kelas.balancebook.util.ApiErrorParser
import com.kelas.balancebook.util.AppSigningInfo
import com.kelas.balancebook.util.ThemeManager
import com.kelas.balancebook.util.applySystemBarInsets
import kotlinx.coroutines.launch

class LoginActivity : AppCompatActivity() {

    companion object {
        private const val TAG = "LoginActivity"
    }

    private lateinit var binding: ActivityLoginBinding
    private lateinit var googleSignInClient: GoogleSignInClient
    private lateinit var firebaseAuth: FirebaseAuth

    private val googleSignInLauncher =
        registerForActivityResult(ActivityResultContracts.StartActivityForResult()) { result ->
            // PENTING: baca ApiException DULU. Saat sign-in gagal, Google tetap
            // mengembalikan RESULT_CANCELED, sehingga pengecekan resultCode lebih
            // dulu akan menyembunyikan kode error asli (mis. 10 / 12500).
            val task = if (result.data == null) {
                null
            } else {
                GoogleSignIn.getSignedInAccountFromIntent(result.data)
            }

            try {
                val account = task?.getResult(ApiException::class.java)
                val idToken = account?.idToken

                if (idToken.isNullOrBlank()) {
                    Log.e(TAG, "Google idToken kosong (resultCode=${result.resultCode})")
                    Toast.makeText(
                        this,
                        "Google tidak mengirim token. Periksa konfigurasi OAuth (SHA-1 & Web client ID).",
                        Toast.LENGTH_LONG
                    ).show()
                    binding.btnGoogle.isEnabled = true
                    return@registerForActivityResult
                }

                authenticateWithFirebase(idToken)
            } catch (exception: ApiException) {
                Log.e(TAG, "Google sign-in gagal, code=${exception.statusCode}", exception)
                binding.btnGoogle.isEnabled = true

                if (exception.statusCode == GoogleSignInStatusCodes.SIGN_IN_CANCELLED) {
                    Toast.makeText(this, "Login Google dibatalkan", Toast.LENGTH_SHORT).show()
                    return@registerForActivityResult
                }

                if (exception.statusCode == 10 || exception.statusCode == 12500) {
                    // Konfigurasi sertifikat/OAuth belum lengkap: tampilkan panduan
                    // + sidik jari APK yang terpasang, bukan sekadar toast singkat.
                    showGoogleSetupDialog(exception.statusCode)
                    return@registerForActivityResult
                }

                Toast.makeText(
                    this,
                    googleErrorMessage(exception.statusCode),
                    Toast.LENGTH_LONG
                ).show()
            }
        }

    /**
     * Terjemahan kode error Google Sign-In yang paling sering muncul, supaya
     * masalah konfigurasi (yang harus diperbaiki di Google Cloud / Firebase)
     * langsung jelas penyebabnya, bukan sekadar "gagal".
     */
    private fun googleErrorMessage(statusCode: Int): String = when (statusCode) {
        10 -> "Google Sign-In gagal (10: DEVELOPER_ERROR).\n" +
            "Sidik jari SHA-1 aplikasi belum terdaftar di OAuth client Android. " +
            "Tambahkan SHA-1 debug di Firebase/Google Cloud, lalu unduh ulang google-services.json."

        12500 -> "Google Sign-In gagal (12500: SIGN_IN_FAILED).\n" +
            "Biasanya karena SHA-1 belum terdaftar atau OAuth consent screen belum diisi."

        12501 -> "Login Google dibatalkan"
        12502 -> "Google Sign-In sedang berjalan, coba lagi sebentar"
        7 -> "Google Sign-In gagal (7: NETWORK_ERROR). Periksa koneksi internet."
        8 -> "Google Sign-In gagal (8: INTERNAL_ERROR). Coba lagi."
        else -> "Google Sign-In gagal (kode $statusCode)"
    }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)

        ApiClient.init(this)
        ThemeManager.applyStoredTheme(this)

        if (SessionManager.isLoggedIn(this)) {
            startActivity(Intent(this, MainActivity::class.java))
            finish()
            return
        }

        binding = ActivityLoginBinding.inflate(layoutInflater)
        setContentView(binding.root)
        applySystemBarInsets(binding.root)
        firebaseAuth = FirebaseAuth.getInstance()
        setupGoogleSignIn()

        binding.cardLogin.apply {
            alpha = 0f
            translationY = 24f
            animate().alpha(1f).translationY(0f).setDuration(260).start()
        }

        binding.etEmail.doAfterTextChanged { binding.tilEmail.error = null }
        binding.etPassword.doAfterTextChanged { binding.tilPassword.error = null }

        binding.btnLogin.setOnClickListener {
            val email = binding.etEmail.text.toString().trim()
            // JANGAN trim password: spasi bisa jadi bagian sah dari kata sandi.
            val password = binding.etPassword.text.toString()

            if (email.isEmpty()) {
                binding.tilEmail.error = "Email tidak boleh kosong"
                return@setOnClickListener
            }
            if (!android.util.Patterns.EMAIL_ADDRESS.matcher(email).matches()) {
                binding.tilEmail.error = "Format email tidak valid"
                return@setOnClickListener
            }
            if (password.isEmpty()) {
                binding.tilPassword.error = "Kata sandi tidak boleh kosong"
                return@setOnClickListener
            }

            binding.tilEmail.error = null
            binding.tilPassword.error = null

            authenticate(email, password)
        }

        binding.tvGoToRegister.setOnClickListener {
            startActivity(Intent(this, RegisterActivity::class.java))
        }

        binding.tvForgot.setOnClickListener {
            // TODO: Implement forgot password flow
            Toast.makeText(this, "Fitur lupa kata sandi segera hadir", Toast.LENGTH_SHORT).show()
        }

        binding.btnGoogle.setOnClickListener {
            startGoogleLogin()
        }
    }

    private fun setupGoogleSignIn() {
        val webClientId = resolveWebClientId()
        if (webClientId.isBlank()) {
            Log.e(TAG, "Web client ID kosong. Cek google-services.json dan strings.xml")
            return
        }

        val gso = GoogleSignInOptions.Builder(GoogleSignInOptions.DEFAULT_SIGN_IN)
            .requestEmail()
            .requestIdToken(webClientId)
            .build()

        googleSignInClient = GoogleSignIn.getClient(this, gso)
    }

    private fun resolveWebClientId(): String {
        val fromFirebase = runCatching { getString(R.string.default_web_client_id) }.getOrNull()
        if (!fromFirebase.isNullOrBlank()) {
            return fromFirebase
        }

        val fromManual = getString(R.string.google_web_client_id)
        if (fromManual.startsWith("YOUR_WEB_CLIENT_ID")) {
            return ""
        }

        return fromManual
    }

    private fun startGoogleLogin() {
        if (!::googleSignInClient.isInitialized) {
            Toast.makeText(
                this,
                "Google Sign-In belum dikonfigurasi",
                Toast.LENGTH_SHORT
            ).show()
            return
        }

        binding.btnGoogle.isEnabled = false
        googleSignInClient.signOut().addOnCompleteListener {
            googleSignInLauncher.launch(googleSignInClient.signInIntent)
        }
    }

    private fun authenticate(email: String, password: String) {
        binding.btnLogin.isEnabled = false

        lifecycleScope.launch {
            runCatching {
                ApiClient.service(this@LoginActivity).login(
                    LoginRequest(email = email, password = password)
                )
            }.onSuccess { response ->
                SessionManager.saveSession(this@LoginActivity, response.token, response.user)
                startActivity(Intent(this@LoginActivity, MainActivity::class.java))
                finish()
            }.onFailure {
                Toast.makeText(
                    this@LoginActivity,
                    ApiErrorParser.parse(it),
                    Toast.LENGTH_SHORT
                ).show()
            }

            binding.btnLogin.isEnabled = true
        }
    }

    private fun loginWithGoogleToken(idToken: String) {
        lifecycleScope.launch {
            runCatching {
                ApiClient.service(this@LoginActivity).googleLogin(
                    GoogleLoginRequest(idToken = idToken)
                )
            }.onSuccess { response ->
                SessionManager.saveSession(this@LoginActivity, response.token, response.user)
                startActivity(Intent(this@LoginActivity, MainActivity::class.java))
                finish()
            }.onFailure {
                Toast.makeText(
                    this@LoginActivity,
                    ApiErrorParser.parse(it),
                    Toast.LENGTH_SHORT
                ).show()
            }

            binding.btnGoogle.isEnabled = true
        }
    }

    /**
     * Panduan aktivasi Login Google: menampilkan SHA-1/SHA-256 APK yang sedang
     * terpasang, bisa disalin sekali tekan, plus tautan ke Firebase Console.
     */
    private fun showGoogleSetupDialog(statusCode: Int) {
        val sha1 = AppSigningInfo.sha1(this) ?: "(gagal dibaca)"
        val sha256 = AppSigningInfo.sha256(this) ?: "(gagal dibaca)"

        MaterialAlertDialogBuilder(this)
            .setTitle("Aktifkan Login Google")
            .setMessage(getString(R.string.google_setup_message, sha1, sha256, statusCode))
            .setPositiveButton("Salin SHA-1") { _, _ ->
                copyToClipboard(sha1, "SHA-1 BalanceBook")
                Toast.makeText(this, "SHA-1 disalin", Toast.LENGTH_SHORT).show()
            }
            .setNeutralButton("Buka Firebase") { _, _ ->
                openUrl("https://console.firebase.google.com/project/trashcare-2606b/settings/general")
            }
            .setNegativeButton("Tutup", null)
            .show()
    }

    private fun copyToClipboard(text: String, label: String) {
        val clipboard = getSystemService(Context.CLIPBOARD_SERVICE) as ClipboardManager
        clipboard.setPrimaryClip(ClipData.newPlainText(label, text))
    }

    private fun openUrl(url: String) {
        runCatching {
            startActivity(Intent(Intent.ACTION_VIEW, Uri.parse(url)))
        }.onFailure {
            Toast.makeText(this, "Tidak ada aplikasi browser", Toast.LENGTH_SHORT).show()
        }
    }

    private fun authenticateWithFirebase(idToken: String) {
        val credential = GoogleAuthProvider.getCredential(idToken, null)

        firebaseAuth.signInWithCredential(credential)
            .addOnSuccessListener {
                loginWithGoogleToken(idToken)
            }
            .addOnFailureListener { exception ->
                Log.e(TAG, "Firebase signInWithCredential gagal", exception)
                Toast.makeText(
                    this,
                    exception.message ?: "Autentikasi Firebase gagal",
                    Toast.LENGTH_SHORT
                ).show()
                binding.btnGoogle.isEnabled = true
            }
    }
}
