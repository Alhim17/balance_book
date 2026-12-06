package com.kelas.balancebook.ui.settings

import android.content.Intent
import android.content.ContentValues
import android.os.Build
import android.os.Environment
import android.provider.MediaStore
import android.os.Bundle
import android.view.LayoutInflater
import android.view.View
import android.view.ViewGroup
import android.widget.Toast
import androidx.fragment.app.Fragment
import androidx.lifecycle.lifecycleScope
import com.google.android.gms.auth.api.signin.GoogleSignIn
import com.google.android.gms.auth.api.signin.GoogleSignInOptions
import com.google.firebase.auth.FirebaseAuth
import com.kelas.balancebook.LoginActivity
import com.kelas.balancebook.R
import com.kelas.balancebook.data.local.SessionManager
import com.kelas.balancebook.data.remote.ApiClient
import com.kelas.balancebook.data.remote.UpdateSettingsRequest
import com.kelas.balancebook.databinding.FragmentSettingsBinding
import com.kelas.balancebook.util.AppLock
import com.kelas.balancebook.util.AppScope
import com.kelas.balancebook.util.AuthErrorHandler
import com.kelas.balancebook.util.BiometricAuth
import com.kelas.balancebook.util.retryOnNetworkError
import com.kelas.balancebook.util.ThemeManager
import kotlinx.coroutines.launch
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import java.io.File
import java.text.SimpleDateFormat
import java.util.Date
import java.util.Locale

class SettingsFragment : Fragment() {

    private var _binding: FragmentSettingsBinding? = null
    private val binding get() = _binding!!

    private var exportInProgress = false

    override fun onCreateView(
        inflater: LayoutInflater,
        container: ViewGroup?,
        savedInstanceState: Bundle?
    ): View {
        _binding = FragmentSettingsBinding.inflate(inflater, container, false)
        return binding.root
    }

    override fun onViewCreated(view: View, savedInstanceState: Bundle?) {
        super.onViewCreated(view, savedInstanceState)

        val localUser = SessionManager.getUser(requireContext())
        binding.tvUserName.text = localUser?.name ?: "-"
        binding.tvUserEmail.text = localUser?.email ?: "-"
        updateAvatarInitials(localUser?.name)
        setCurrencySubtitle(localUser?.currency)
        binding.switchDarkMode.isChecked = ThemeManager.isDarkStored(requireContext())

        binding.ivBack.setOnClickListener {
            requireActivity().onBackPressedDispatcher.onBackPressed()
        }

        // Currency dikunci ke IDR -> baris tidak lagi membuka pilihan USD/EUR.
        binding.rowCurrency.isClickable = false
        binding.rowCurrency.isFocusable = false

        binding.rowDarkMode.setOnClickListener {
            val newValue = !binding.switchDarkMode.isChecked
            applyDarkMode(newValue)
        }

        // Kunci verifikasi wajah/sidik jari (data tetap di perangkat).
        binding.switchBiometric.isChecked = AppLock.isEnabled(requireContext())
        binding.rowBiometric.setOnClickListener { toggleAppLock() }

        binding.rowExport.setOnClickListener {
            exportCsv()
        }

        binding.btnLogout.setOnClickListener {
            logout()
        }

        refreshProfileAndSettings()
    }

    /**
     * Terapkan tema optimistis dari pilihan user di perangkat, lalu sinkronkan
     * ke server di latar belakang.
     *
     * Catatan penting: [ThemeManager.setAndApply] memicu recreate Activity,
     * jadi sinkronisasi TIDAK boleh memakai `viewLifecycleOwner.lifecycleScope`
     * (akan ikut dibatalkan). Dipakai [AppScope] agar tetap jalan.
     */
    private fun applyDarkMode(newValue: Boolean) {
        binding.switchDarkMode.isChecked = newValue
        ThemeManager.setAndApply(requireContext(), newValue)
        syncDarkModeToServer(newValue)
    }

    /** Kirim pilihan mode gelap ke server (application context, tahan recreate). */
    private fun syncDarkModeToServer(darkMode: Boolean) {
        val appContext = requireContext().applicationContext

        AppScope.scope.launch {
            retryOnNetworkError(attempts = 3, delayMs = 700L) {
                val response = ApiClient.service(appContext).updateSettings(
                    UpdateSettingsRequest(darkMode = darkMode)
                )
                SessionManager.saveUser(appContext, response.user)
            }.onFailure {
                // Pilihan lokal tetap berlaku; hanya sinkronisasi yang tertunda.
                android.util.Log.w(
                    "SettingsFragment",
                    "Gagal sinkron mode gelap ke server: ${it.message}",
                )
            }
        }
    }

    private fun refreshProfileAndSettings() {
        viewLifecycleOwner.lifecycleScope.launch {
            runCatching {
                // `me.user` sudah memuat currency & dark_mode -> cukup satu request.
                val me = ApiClient.service(requireContext()).me().user

                binding.tvUserName.text = me.name
                binding.tvUserEmail.text = me.email
                updateAvatarInitials(me.name)
                setCurrencySubtitle(me.currency)

                // Nilai server hanya dipakai bila user belum memilih sendiri di perangkat.
                ThemeManager.syncFromServer(requireContext(), me.darkMode)
                binding.switchDarkMode.isChecked = ThemeManager.isDarkStored(requireContext())

                SessionManager.saveUser(requireContext(), me)
            }.onFailure {
                if (!AuthErrorHandler.handleIfUnauthorized(requireContext(), it)) {
                    Toast.makeText(requireContext(), "Gagal memuat profil", Toast.LENGTH_SHORT).show()
                }
            }
        }
    }

    private fun updateSettings(
        currency: String? = null,
        name: String? = null,
        darkMode: Boolean? = null,
        onFailure: (() -> Unit)? = null
    ) {
        viewLifecycleOwner.lifecycleScope.launch {
            // retryOnNetworkError: adb reverse kadang menutup koneksi pertama.
            retryOnNetworkError {
                val response = ApiClient.service(requireContext()).updateSettings(
                    UpdateSettingsRequest(name = name, currency = currency, darkMode = darkMode)
                )
                SessionManager.saveUser(requireContext(), response.user)
                setCurrencySubtitle(response.user.currency)
            }.onFailure {
                onFailure?.invoke()
                if (!AuthErrorHandler.handleIfUnauthorized(requireContext(), it)) {
                    Toast.makeText(requireContext(), "Gagal update pengaturan", Toast.LENGTH_SHORT).show()
                }
            }
        }
    }

    /**
     * Aktifkan/nonaktifkan kunci aplikasi.
     *
     * Saat mengaktifkan, user harus lolos verifikasi satu kali dulu supaya
     * terbukti sensor benar-benar berfungsi (bukan sekadar switch yang menyala).
     */
    private fun toggleAppLock() {
        val wantEnable = !binding.switchBiometric.isChecked

        if (!wantEnable) {
            AppLock.setEnabled(requireContext(), false)
            binding.switchBiometric.isChecked = false
            Toast.makeText(requireContext(), "Kunci verifikasi dimatikan", Toast.LENGTH_SHORT).show()
            return
        }

        if (BiometricAuth.availability(requireContext()) != BiometricAuth.Availability.READY) {
            binding.switchBiometric.isChecked = false
            Toast.makeText(
                requireContext(),
                BiometricAuth.unavailableMessage(requireContext()),
                Toast.LENGTH_LONG
            ).show()
            return
        }

        BiometricAuth.authenticate(
            activity = requireActivity(),
            title = getString(R.string.lock_title),
            subtitle = "Verifikasi sekali untuk mengaktifkan kunci aplikasi",
            onSuccess = {
                AppLock.setEnabled(requireContext(), true)
                binding.switchBiometric.isChecked = true
                Toast.makeText(
                    requireContext(),
                    "Kunci verifikasi aktif",
                    Toast.LENGTH_SHORT
                ).show()
            },
            onError = { message ->
                binding.switchBiometric.isChecked = false
                Toast.makeText(requireContext(), message, Toast.LENGTH_LONG).show()
            },
        )
    }

    private fun exportCsv() {
        if (exportInProgress) return
        exportInProgress = true
        binding.rowExport.isEnabled = false

        viewLifecycleOwner.lifecycleScope.launch {
            runCatching {
                val response = ApiClient.service(requireContext()).exportCsv()
                if (!response.isSuccessful) error("Export gagal")
                val body = response.body() ?: error("File CSV kosong")
                val fileName = "balancebook-transactions-${SimpleDateFormat("yyyyMMdd-HHmmss", Locale.US).format(Date())}.csv"
                val savedPath = saveCsvToStorage(fileName, body)
                Toast.makeText(requireContext(), "Export berhasil: $savedPath", Toast.LENGTH_LONG).show()
            }.onFailure {
                if (!AuthErrorHandler.handleIfUnauthorized(requireContext(), it)) {
                    Toast.makeText(requireContext(), "Gagal export data", Toast.LENGTH_SHORT).show()
                }
            }

            exportInProgress = false
            _binding?.rowExport?.isEnabled = true
        }
    }

    private suspend fun saveCsvToStorage(fileName: String, body: okhttp3.ResponseBody): String = withContext(Dispatchers.IO) {
        // Baca body di thread IO agar tidak memblokir Main thread (mencegah ANR).
        val bytes = body.bytes()
        val context = requireContext().applicationContext

        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.Q) {
            val resolver = context.contentResolver
            val values = ContentValues().apply {
                put(MediaStore.Downloads.DISPLAY_NAME, fileName)
                put(MediaStore.Downloads.MIME_TYPE, "text/csv")
                put(MediaStore.Downloads.RELATIVE_PATH, Environment.DIRECTORY_DOWNLOADS)
                put(MediaStore.Downloads.IS_PENDING, 1)
            }

            val uri = resolver.insert(MediaStore.Downloads.EXTERNAL_CONTENT_URI, values)
                ?: error("Gagal membuat file di Downloads")

            resolver.openOutputStream(uri)?.use { output ->
                output.write(bytes)
                output.flush()
            } ?: error("Gagal menulis file")

            values.clear()
            values.put(MediaStore.Downloads.IS_PENDING, 0)
            resolver.update(uri, values, null, null)

            uri.toString()
        } else {
            val dir = context.getExternalFilesDir(Environment.DIRECTORY_DOWNLOADS)
                ?: context.filesDir
            val file = File(dir, fileName)
            file.writeBytes(bytes)
            file.absolutePath
        }
    }

    /** Tampilkan inisial nama di lingkaran avatar agar profil lebih personal. */
    private fun updateAvatarInitials(rawName: String?) {
        val parts = rawName?.trim().orEmpty().split(Regex("\\s+")).filter { it.isNotEmpty() }
        if (parts.isEmpty()) {
            binding.tvAvatarInitials.visibility = View.GONE
            binding.ivAvatar.setImageResource(R.drawable.ic_person)
            return
        }
        val initials = when (parts.size) {
            1 -> parts[0].take(2)
            else -> "${parts.first().first()}${parts.last().first()}"
        }.uppercase(Locale.getDefault())

        binding.ivAvatar.setImageDrawable(null)
        binding.tvAvatarInitials.text = initials
        binding.tvAvatarInitials.visibility = View.VISIBLE
    }

    /** Aplikasi dikunci ke IDR -> label statis. */
    private fun setCurrencySubtitle(@Suppress("UNUSED_PARAMETER") currency: String?) {
        binding.tvCurrencySub.text = getString(R.string.menu_currency_sub)
    }

    private fun logout() {
        viewLifecycleOwner.lifecycleScope.launch {
            // Coba batalkan token di server; bila offline, sesi lokal tetap dibersihkan.
            val serverLogoutOk = runCatching {
                ApiClient.service(requireContext()).logout()
            }.isSuccess

            FirebaseAuth.getInstance().signOut()

            val webClientId = getString(R.string.google_web_client_id)
            if (!webClientId.startsWith("YOUR_WEB_CLIENT_ID")) {
                val gso = GoogleSignInOptions.Builder(GoogleSignInOptions.DEFAULT_SIGN_IN)
                    .requestEmail()
                    .requestIdToken(webClientId)
                    .build()

                runCatching {
                    GoogleSignIn.getClient(requireContext(), gso).signOut()
                }
            }

            SessionManager.clear(requireContext())

            if (!serverLogoutOk) {
                Toast.makeText(
                    requireContext(),
                    "Logout lokal (offline) — token server mungkin masih aktif",
                    Toast.LENGTH_LONG
                ).show()
            }

            val intent = Intent(requireContext(), LoginActivity::class.java)
            intent.flags = Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_CLEAR_TASK
            startActivity(intent)
        }
    }

    override fun onDestroyView() {
        super.onDestroyView()
        _binding = null
    }
}
