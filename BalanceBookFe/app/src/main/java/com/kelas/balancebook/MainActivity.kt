package com.kelas.balancebook

import android.content.Intent
import android.os.Bundle
import android.view.View
import androidx.appcompat.app.AppCompatActivity
import androidx.navigation.fragment.NavHostFragment
import androidx.navigation.ui.setupWithNavController
import com.kelas.balancebook.data.local.SessionManager
import com.kelas.balancebook.data.remote.ApiClient
import com.kelas.balancebook.databinding.ActivityMainBinding
import com.kelas.balancebook.util.AppLock
import com.kelas.balancebook.util.BiometricAuth
import com.kelas.balancebook.util.ThemeManager
import com.kelas.balancebook.util.applySystemBarInsets

class MainActivity : AppCompatActivity() {

    private lateinit var binding: ActivityMainBinding

    /** True bila layar kunci sedang tampil (konten disembunyikan). */
    private var locked = false

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)

        ApiClient.init(this)
        ThemeManager.applyStoredTheme(this)

        if (!SessionManager.isLoggedIn(this)) {
            startActivity(Intent(this, LoginActivity::class.java))
            finish()
            return
        }

        binding = ActivityMainBinding.inflate(layoutInflater)
        setContentView(binding.root)
        applySystemBarInsets(binding.root)

        val navHostFragment = supportFragmentManager
            .findFragmentById(R.id.nav_host_fragment) as NavHostFragment
        val navController = navHostFragment.navController

        binding.bottomNavigation.setupWithNavController(navController)

        binding.fabAdd.setOnClickListener {
            startActivity(Intent(this, AddTransactionActivity::class.java))
        }

        binding.btnUnlock.setOnClickListener { requestUnlock() }

        binding.tvLockSignOut.setOnClickListener {
            SessionManager.clear(this)
            startActivity(Intent(this, LoginActivity::class.java))
            finish()
        }
    }

    override fun onStart() {
        super.onStart()

        // Kunci lagi hanya bila aplikasi benar-benar ditinggalkan cukup lama
        // (lihat AppLock.GRACE_MS), supaya tidak mengganggu saat pindah layar.
        if (AppLock.isEnabled(this) && AppLock.shouldLock(this)) {
            showLockScreen(autoPrompt = true)
        }
    }

    override fun onStop() {
        super.onStop()
        // Setiap kali aplikasi ditinggalkan, tandai belum terverifikasi.
        if (AppLock.isEnabled(this)) {
            locked = true
        }
    }

    /** Tampilkan layar kunci dan (opsional) langsung minta verifikasi. */
    private fun showLockScreen(autoPrompt: Boolean) {
        locked = true
        binding.lockOverlay.visibility = View.VISIBLE
        binding.lockOverlay.isClickable = true
        binding.tvLockMessage.visibility = View.GONE

        when (BiometricAuth.availability(this)) {
            BiometricAuth.Availability.READY -> if (autoPrompt) requestUnlock()

            BiometricAuth.Availability.NOT_ENROLLED,
            BiometricAuth.Availability.NO_HARDWARE,
            BiometricAuth.Availability.UNAVAILABLE -> {
                // Perangkat berubah (mis. semua wajah/sidik jari dihapus):
                // jangan kunci user selamanya — matikan fitur dan beri tahu.
                AppLock.setEnabled(this, false)
                hideLockScreen()
                android.widget.Toast.makeText(
                    this,
                    BiometricAuth.unavailableMessage(this) + " Kunci aplikasi dimatikan.",
                    android.widget.Toast.LENGTH_LONG,
                ).show()
            }
        }
    }

    private fun hideLockScreen() {
        locked = false
        binding.lockOverlay.visibility = View.GONE
        AppLock.markUnlocked(this)
    }

    private fun requestUnlock() {
        binding.btnUnlock.isEnabled = false
        binding.tvLockMessage.visibility = View.GONE

        BiometricAuth.authenticate(
            activity = this,
            title = getString(R.string.lock_title),
            subtitle = getString(R.string.lock_prompt_subtitle),
            onSuccess = {
                binding.btnUnlock.isEnabled = true
                hideLockScreen()
            },
            onError = { message ->
                binding.btnUnlock.isEnabled = true
                binding.tvLockMessage.text = message
                binding.tvLockMessage.visibility = View.VISIBLE
            },
        )
    }
}
