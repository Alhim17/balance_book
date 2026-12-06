package com.kelas.balancebook

import android.content.Intent
import android.content.res.ColorStateList
import android.os.Bundle
import android.os.CountDownTimer
import android.view.View
import android.widget.ImageView
import android.widget.TextView
import android.widget.Toast
import androidx.appcompat.app.AppCompatActivity
import androidx.core.content.ContextCompat
import androidx.core.widget.ImageViewCompat
import androidx.core.widget.doAfterTextChanged
import androidx.lifecycle.lifecycleScope
import com.kelas.balancebook.data.local.SessionManager
import com.kelas.balancebook.data.remote.ApiClient
import com.kelas.balancebook.data.remote.RegisterRequest
import com.kelas.balancebook.data.remote.VerifyOtpRequest
import com.kelas.balancebook.databinding.ActivityRegisterBinding
import com.kelas.balancebook.util.ApiErrorParser
import com.kelas.balancebook.util.PasswordValidator
import com.kelas.balancebook.util.ThemeManager
import com.kelas.balancebook.util.applySystemBarInsets
import kotlinx.coroutines.launch

/**
 * Pendaftaran dua langkah:
 *
 *  1. Form (nama, email, password) -> POST /api/register
 *     Server mengirim kode OTP ke email; akun BELUM dibuat.
 *     Password wajib >= 8 karakter, minimal 1 huruf kapital, dan minimal 1 angka.
 *  2. Input 6 digit kode -> POST /api/register/verify
 *     Kode benar -> akun dibuat, token diterbitkan, langsung masuk aplikasi.
 */
class RegisterActivity : AppCompatActivity() {

    private lateinit var binding: ActivityRegisterBinding

    /** Data form langkah 1 yang dipakai ulang saat kirim ulang / verifikasi. */
    private var pendingRequest: RegisterRequest? = null

    private var resendTimer: CountDownTimer? = null

    override fun onCreate(savedInstanceState: Bundle?) {
        // Terapkan mode gelap/terang tersimpan SEBELUM view dibuat.
        ThemeManager.applyStoredTheme(this)
        super.onCreate(savedInstanceState)
        binding = ActivityRegisterBinding.inflate(layoutInflater)
        setContentView(binding.root)
        applySystemBarInsets(binding.root)

        binding.cardRegister.apply {
            alpha = 0f
            translationY = 24f
            animate().alpha(1f).translationY(0f).setDuration(260).start()
        }

        binding.ivBackArrow.setOnClickListener {
            if (binding.otpStep.visibility == View.VISIBLE) {
                showFormStep()
            } else {
                finish()
            }
        }

        setupFieldWatchers()
        updatePasswordRulesUi("")

        binding.btnRegister.setOnClickListener {
            val name = binding.etName.text.toString().trim()
            val email = binding.etEmail.text.toString().trim()
            // JANGAN trim password (bisa merusak kata sandi ber-spasi).
            val password = binding.etPassword.text.toString()
            val confirmPassword = binding.etConfirmPassword.text.toString()

            binding.tilName.error = null
            binding.tilEmail.error = null
            binding.tilPassword.error = null
            binding.tilConfirmPassword.error = null

            if (name.isEmpty()) {
                binding.tilName.error = "Nama tidak boleh kosong"
                binding.etName.requestFocus()
                return@setOnClickListener
            }
            if (email.isEmpty()) {
                binding.tilEmail.error = "Email tidak boleh kosong"
                binding.etEmail.requestFocus()
                return@setOnClickListener
            }
            if (!android.util.Patterns.EMAIL_ADDRESS.matcher(email).matches()) {
                binding.tilEmail.error = "Format email tidak valid"
                binding.etEmail.requestFocus()
                return@setOnClickListener
            }

            val passwordCheck = PasswordValidator.evaluate(password)
            if (!passwordCheck.isValid) {
                binding.tilPassword.error = passwordCheck.errorMessage()
                binding.etPassword.requestFocus()
                return@setOnClickListener
            }

            if (password != confirmPassword) {
                binding.tilConfirmPassword.error = "Kata sandi tidak cocok"
                binding.etConfirmPassword.requestFocus()
                return@setOnClickListener
            }

            requestOtp(
                RegisterRequest(
                    name = name,
                    email = email,
                    password = password,
                    passwordConfirmation = confirmPassword
                )
            )
        }

        binding.tvGoToLogin.setOnClickListener {
            finish()
        }

        binding.btnVerifyOtp.setOnClickListener { verifyOtp() }

        binding.btnResendOtp.setOnClickListener { resendOtp() }

        binding.tvBackToForm.setOnClickListener {
            showFormStep()
        }
    }

    private fun setupFieldWatchers() {
        binding.etName.doAfterTextChanged { binding.tilName.error = null }
        binding.etEmail.doAfterTextChanged { binding.tilEmail.error = null }
        binding.etPassword.doAfterTextChanged { editable ->
            binding.tilPassword.error = null
            updatePasswordRulesUi(editable?.toString().orEmpty())
        }
        binding.etConfirmPassword.doAfterTextChanged { binding.tilConfirmPassword.error = null }
        binding.etOtp.doAfterTextChanged { binding.tilOtp.error = null }
    }

    private fun updatePasswordRulesUi(password: String) {
        val eval = PasswordValidator.evaluate(password)
        bindRuleRow(binding.ivRuleLength, binding.tvRuleLength, eval.hasMinLength)
        bindRuleRow(binding.ivRuleUppercase, binding.tvRuleUppercase, eval.hasUppercase)
        bindRuleRow(binding.ivRuleNumber, binding.tvRuleNumber, eval.hasDigit)

        val neutralColor = ContextCompat.getColor(this, R.color.colorStrengthNeutral)
        val weakColor = ContextCompat.getColor(this, R.color.colorExpense)
        val mediumColor = ContextCompat.getColor(this, R.color.colorWarning)
        val strongColor = ContextCompat.getColor(this, R.color.colorPrimary)

        val (strengthText, activeColor) = when {
            password.isEmpty() -> "Belum diisi" to ContextCompat.getColor(this, R.color.colorTextSecondary)
            eval.isValid -> "Kuat" to strongColor
            eval.satisfiedCount == 2 -> "Hampir memenuhi" to mediumColor
            else -> "Belum memenuhi" to weakColor
        }
        binding.tvPasswordStrength.text = strengthText
        binding.tvPasswordStrength.setTextColor(activeColor)

        val bars = listOf(binding.strengthBar1, binding.strengthBar2, binding.strengthBar3)
        bars.forEachIndexed { index, view ->
            val barColor = if (password.isNotEmpty() && index < eval.satisfiedCount) activeColor else neutralColor
            view.setBackgroundColor(barColor)
        }
    }

    private fun bindRuleRow(icon: ImageView, label: TextView, satisfied: Boolean) {
        val color = ContextCompat.getColor(
            this,
            if (satisfied) R.color.colorIncome else R.color.colorTextSecondary
        )
        icon.setImageResource(
            if (satisfied) R.drawable.ic_check_circle else R.drawable.ic_circle_outline
        )
        ImageViewCompat.setImageTintList(icon, ColorStateList.valueOf(color))
        label.setTextColor(color)
    }

    override fun onDestroy() {
        resendTimer?.cancel()
        super.onDestroy()
    }

    /** Langkah 1: minta kode OTP dikirim ke email. */
    private fun requestOtp(request: RegisterRequest) {
        binding.btnRegister.isEnabled = false

        lifecycleScope.launch {
            runCatching {
                ApiClient.service(this@RegisterActivity).requestRegistrationOtp(request)
            }.onSuccess { response ->
                pendingRequest = request
                showOtpStep(response.email, response.resendIn, response.expiresIn)
                Toast.makeText(this@RegisterActivity, response.message, Toast.LENGTH_LONG).show()
            }.onFailure {
                val parsed = ApiErrorParser.parse(it)
                Toast.makeText(this@RegisterActivity, parsed, Toast.LENGTH_LONG).show()
            }

            binding.btnRegister.isEnabled = true
        }
    }

    /** Langkah 2: kirim kode ke server untuk diverifikasi. */
    private fun verifyOtp() {
        val request = pendingRequest ?: run {
            showFormStep()
            return
        }
        val code = binding.etOtp.text.toString().trim()

        binding.tilOtp.error = null

        if (code.length != 6) {
            binding.tilOtp.error = "Kode OTP terdiri dari 6 digit"
            return
        }

        binding.btnVerifyOtp.isEnabled = false

        lifecycleScope.launch {
            runCatching {
                ApiClient.service(this@RegisterActivity).verifyRegistrationOtp(
                    VerifyOtpRequest(email = request.email.trim(), code = code)
                )
            }.onSuccess { response ->
                SessionManager.saveSession(this@RegisterActivity, response.token, response.user)
                startActivity(Intent(this@RegisterActivity, MainActivity::class.java))
                finish()
            }.onFailure { throwable ->
                // Kode salah / kedaluwarsa ditampilkan di field OTP, bukan toast saja.
                binding.tilOtp.error = ApiErrorParser.parse(throwable)
                binding.etOtp.setText("")
            }

            binding.btnVerifyOtp.isEnabled = true
        }
    }

    /** Kirim ulang kode memakai data form yang sama. */
    private fun resendOtp() {
        val request = pendingRequest ?: return
        binding.btnResendOtp.isEnabled = false
        requestOtp(request)
    }

    private fun showOtpStep(email: String, resendSeconds: Int, expiresSeconds: Int) {
        binding.formStep.visibility = View.GONE
        binding.otpStep.visibility = View.VISIBLE
        binding.tvBack.text = "Verifikasi Email"
        binding.tvHeaderSubtitle.text = getString(R.string.register_subtitle_step2)
        binding.tvStep1Pill.setBackgroundResource(R.drawable.bg_step_pill_inactive)
        binding.tvStep2Pill.setBackgroundResource(R.drawable.bg_step_pill_active)
        binding.tvOtpSubtitle.text =
            "Masukkan 6 digit kode yang dikirim ke $email. Kode berlaku ${expiresSeconds / 60} menit."
        binding.etOtp.setText("")
        binding.tilOtp.error = null
        binding.etOtp.requestFocus()
        startResendCooldown(resendSeconds)
    }

    private fun showFormStep() {
        resendTimer?.cancel()
        binding.otpStep.visibility = View.GONE
        binding.formStep.visibility = View.VISIBLE
        binding.tvBack.text = getString(R.string.register_title)
        binding.tvHeaderSubtitle.text = getString(R.string.register_subtitle_step1)
        binding.tvStep1Pill.setBackgroundResource(R.drawable.bg_step_pill_active)
        binding.tvStep2Pill.setBackgroundResource(R.drawable.bg_step_pill_inactive)
        binding.btnResendOtp.isEnabled = true
        binding.btnResendOtp.text = "Kirim ulang kode"
    }

    /** Tombol "Kirim ulang kode" nonaktif selama masa tunggu server. */
    private fun startResendCooldown(seconds: Int) {
        resendTimer?.cancel()

        if (seconds <= 0) {
            binding.btnResendOtp.isEnabled = true
            binding.btnResendOtp.text = "Kirim ulang kode"
            return
        }

        binding.btnResendOtp.isEnabled = false

        resendTimer = object : CountDownTimer(seconds * 1000L, 1000L) {
            override fun onTick(millisUntilFinished: Long) {
                val left = (millisUntilFinished / 1000L).toInt() + 1
                binding.btnResendOtp.text = "Kirim ulang dalam ${left}s"
            }

            override fun onFinish() {
                binding.btnResendOtp.isEnabled = true
                binding.btnResendOtp.text = "Kirim ulang kode"
            }
        }.start()
    }
}
