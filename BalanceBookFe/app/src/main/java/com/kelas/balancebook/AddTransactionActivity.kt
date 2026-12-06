package com.kelas.balancebook

import android.app.DatePickerDialog
import android.os.Bundle
import android.view.View
import android.view.ViewGroup
import android.widget.ArrayAdapter
import android.widget.TextView
import android.widget.Toast
import androidx.appcompat.app.AlertDialog
import androidx.appcompat.app.AppCompatActivity
import androidx.core.content.ContextCompat
import androidx.lifecycle.lifecycleScope
import com.kelas.balancebook.data.remote.ApiClient
import com.kelas.balancebook.data.remote.CreateTransactionRequest
import com.kelas.balancebook.databinding.ActivityAddTransactionBinding
import com.kelas.balancebook.util.ApiErrorParser
import com.kelas.balancebook.util.AppLock
import com.kelas.balancebook.util.AuthErrorHandler
import com.kelas.balancebook.util.BiometricAuth
import com.kelas.balancebook.util.CurrencyUtils
import com.kelas.balancebook.util.ThemeManager
import com.kelas.balancebook.util.applySystemBarInsets
import kotlinx.coroutines.launch
import java.text.NumberFormat
import java.text.SimpleDateFormat
import java.util.Calendar
import java.util.Locale

class AddTransactionActivity : AppCompatActivity() {

    private lateinit var binding: ActivityAddTransactionBinding
    private var isIncome = false
    private var selectedDateApi = SimpleDateFormat("yyyy-MM-dd", Locale.getDefault()).format(Calendar.getInstance().time)

    // Mode edit: id transaksi yang sedang diedit (null = mode tambah).
    private var editingId: Long? = null

    private val incomeCategories by lazy {
        resources.getStringArray(R.array.categories_income).toList()
    }
    private val expenseCategories by lazy {
        resources.getStringArray(R.array.categories_expense).toList()
    }

    override fun onCreate(savedInstanceState: Bundle?) {
        // Terapkan mode gelap/terang tersimpan SEBELUM view dibuat.
        ThemeManager.applyStoredTheme(this)
        super.onCreate(savedInstanceState)
        binding = ActivityAddTransactionBinding.inflate(layoutInflater)
        setContentView(binding.root)
        applySystemBarInsets(binding.root)

        binding.ivBack.setOnClickListener { finish() }

        // Set default date to today
        updateDateField(Calendar.getInstance())

        editingId = intent.getLongExtra(EXTRA_ID, 0L).takeIf { it > 0L }

        if (editingId != null) {
            binding.tvTitle.setText(R.string.edit_transaction_title)
            binding.btnDelete.visibility = View.VISIBLE
            prefillFromIntent()
        } else {
            binding.tvTitle.setText(R.string.add_transaction_title)
            val type = intent.getStringExtra("type") ?: "expense"
            selectType(isIncome = type == "income")
        }

        binding.btnTypeIncome.setOnClickListener { selectType(isIncome = true) }
        binding.btnTypeExpense.setOnClickListener { selectType(isIncome = false) }

        binding.etDate.setOnClickListener { showDatePicker() }
        binding.containerDate.setOnClickListener { showDatePicker() }

        binding.btnSave.setOnClickListener {
            if (validateInputs()) {
                saveTransaction()
            }
        }

        binding.btnDelete.setOnClickListener {
            confirmDelete()
        }
    }

    override fun onStart() {
        super.onStart()
        if (AppLock.isEnabled(this) && AppLock.shouldLock(this) &&
            BiometricAuth.availability(this) == BiometricAuth.Availability.READY
        ) {
            BiometricAuth.authenticate(
                activity = this,
                title = getString(R.string.lock_title),
                subtitle = getString(R.string.lock_prompt_subtitle),
                onSuccess = { AppLock.markUnlocked(this) },
                onError = { finish() },
            )
        }
    }

    private fun selectType(isIncome: Boolean) {
        this.isIncome = isIncome
        val activeDrawable = ContextCompat.getDrawable(this, R.drawable.bg_chip_period_active)
        val incomeColor = ContextCompat.getColor(this, R.color.colorIncome)
        val expenseColor = ContextCompat.getColor(this, R.color.colorExpense)
        val inactiveColor = ContextCompat.getColor(this, R.color.colorTextSecondary)

        if (isIncome) {
            binding.btnTypeIncome.background = activeDrawable
            binding.btnTypeIncome.setTextColor(incomeColor)
            binding.btnTypeExpense.background = null
            binding.btnTypeExpense.setTextColor(inactiveColor)
            binding.tvCurrencyPrefix.setTextColor(incomeColor)
        } else {
            binding.btnTypeExpense.background = activeDrawable
            binding.btnTypeExpense.setTextColor(expenseColor)
            binding.btnTypeIncome.background = null
            binding.btnTypeIncome.setTextColor(inactiveColor)
            binding.tvCurrencyPrefix.setTextColor(expenseColor)
        }
        updateCategoryAdapter(isIncome)
    }

    private fun updateCategoryAdapter(isIncome: Boolean, preselect: String? = null) {
        val categories = if (isIncome) incomeCategories else expenseCategories
        // Adapter custom: teks putih di panel gelap, item pertama ("Pilih kategori")
        // diberi warna muted, dan item dropdown punya highlight saat ditekan.
        val adapter = object : ArrayAdapter<String>(
            this,
            R.layout.item_spinner_selected,
            categories
        ) {
            override fun getView(position: Int, convertView: View?, parent: ViewGroup): View {
                val view = super.getView(position, convertView, parent) as TextView
                view.setTextColor(itemTextColor(position))
                return view
            }

            override fun getDropDownView(position: Int, convertView: View?, parent: ViewGroup): View {
                val view = super.getDropDownView(position, convertView, parent) as TextView
                view.setTextColor(itemTextColor(position))
                return view
            }

            private fun itemTextColor(position: Int): Int = ContextCompat.getColor(
                this@AddTransactionActivity,
                if (position == 0) R.color.colorHint else R.color.colorTextPrimary
            )
        }
        adapter.setDropDownViewResource(R.layout.item_spinner_dropdown)
        binding.spinnerCategory.adapter = adapter

        if (preselect != null) {
            val index = categories.indexOfFirst { it.equals(preselect, ignoreCase = true) }
            if (index >= 0) binding.spinnerCategory.setSelection(index)
        }
    }

    /** Isi form dari data yang dikirim pemanggil (mode edit). */
    private fun prefillFromIntent() {
        val extraType = intent.getStringExtra(EXTRA_TYPE) ?: "expense"
        selectType(isIncome = extraType == "income")

        val category = intent.getStringExtra(EXTRA_CATEGORY)
        updateCategoryAdapter(isIncome, preselect = category)

        val amount = intent.getDoubleExtra(EXTRA_AMOUNT, 0.0)
        if (amount > 0) {
            val formatted = NumberFormat.getInstance(Locale.forLanguageTag("id-ID")).apply {
                minimumFractionDigits = 0
                maximumFractionDigits = 2
            }.format(amount)
            binding.etAmount.setText(formatted)
        }

        intent.getStringExtra(EXTRA_NOTE)?.let { note ->
            if (note.isNotBlank() && note != "-") binding.etNote.setText(note)
        }

        intent.getStringExtra(EXTRA_DATE)?.let { date ->
            if (date.isNotBlank()) {
                selectedDateApi = date
                renderDateLabel(date)
            }
        }
    }

    private fun showDatePicker() {
        val calendar = Calendar.getInstance()
        runCatching {
            SimpleDateFormat("yyyy-MM-dd", Locale.US).parse(selectedDateApi)
        }.getOrNull()?.let { parsed ->
            calendar.time = parsed
        }

        DatePickerDialog(
            this,
            R.style.Theme_BalanceBook_DatePickerDialog,
            { _, year, month, day ->
                calendar.set(year, month, day)
                updateDateField(calendar)
            },
            calendar.get(Calendar.YEAR),
            calendar.get(Calendar.MONTH),
            calendar.get(Calendar.DAY_OF_MONTH)
        ).apply {
            datePicker.maxDate = System.currentTimeMillis()
        }.show()
    }

    private fun updateDateField(calendar: Calendar) {
        selectedDateApi = SimpleDateFormat("yyyy-MM-dd", Locale.US).format(calendar.time)
        binding.etDate.setText(SimpleDateFormat("dd MMMM yyyy", Locale.forLanguageTag("id-ID")).format(calendar.time))
    }

    private fun renderDateLabel(apiDate: String) {
        val parsed = runCatching {
            SimpleDateFormat("yyyy-MM-dd", Locale.US).parse(apiDate)
        }.getOrNull() ?: return

        binding.etDate.setText(SimpleDateFormat("dd MMMM yyyy", Locale.forLanguageTag("id-ID")).format(parsed))
    }

    private fun validateInputs(): Boolean {
        val amountText = binding.etAmount.text.toString().trim()
        val category = binding.spinnerCategory.selectedItemPosition

        if (amountText.isEmpty()) {
            Toast.makeText(this, "Jumlah belum diisi", Toast.LENGTH_SHORT).show()
            binding.etAmount.requestFocus()
            return false
        }
        val parsed = CurrencyUtils.parseAmount(amountText)
        if (parsed == null || parsed <= 0.0) {
            Toast.makeText(this, "Jumlah tidak valid", Toast.LENGTH_SHORT).show()
            binding.etAmount.requestFocus()
            return false
        }
        if (category == 0) {
            Toast.makeText(this, "Kategori belum dipilih", Toast.LENGTH_SHORT).show()
            return false
        }
        return true
    }

    private fun saveTransaction() {
        val amount = CurrencyUtils.parseAmount(binding.etAmount.text.toString())
            ?: return
        val category = binding.spinnerCategory.selectedItem?.toString().orEmpty()
        val note = binding.etNote.text.toString().trim().ifBlank { null }

        val request = CreateTransactionRequest(
            type = if (isIncome) "income" else "expense",
            category = category,
            note = note,
            amount = amount,
            transactionDate = selectedDateApi
        )

        binding.btnSave.isEnabled = false

        lifecycleScope.launch {
            runCatching {
                val api = ApiClient.service(this@AddTransactionActivity)
                val id = editingId
                if (id != null) {
                    api.updateTransaction(id, request)
                } else {
                    api.createTransaction(request)
                }
            }.onSuccess {
                Toast.makeText(
                    this@AddTransactionActivity,
                    if (editingId != null) getString(R.string.transaction_updated) else "Transaction saved",
                    Toast.LENGTH_SHORT
                ).show()
                setResult(RESULT_OK)
                finish()
            }.onFailure {
                if (!AuthErrorHandler.handleIfUnauthorized(this@AddTransactionActivity, it)) {
                    Toast.makeText(
                        this@AddTransactionActivity,
                        ApiErrorParser.parse(it),
                        Toast.LENGTH_SHORT
                    ).show()
                }
            }

            binding.btnSave.isEnabled = true
        }
    }

    private fun confirmDelete() {
        val id = editingId ?: return

        AlertDialog.Builder(this)
            .setTitle(R.string.delete_transaction_confirm_title)
            .setMessage(R.string.delete_transaction_confirm_message)
            .setPositiveButton(R.string.action_delete) { _, _ -> deleteTransaction(id) }
            .setNegativeButton(R.string.action_cancel, null)
            .show()
    }

    private fun deleteTransaction(id: Long) {
        binding.btnDelete.isEnabled = false
        binding.btnSave.isEnabled = false

        lifecycleScope.launch {
            runCatching {
                ApiClient.service(this@AddTransactionActivity).deleteTransaction(id)
            }.onSuccess {
                Toast.makeText(this@AddTransactionActivity, R.string.transaction_deleted, Toast.LENGTH_SHORT).show()
                setResult(RESULT_OK)
                finish()
            }.onFailure {
                if (!AuthErrorHandler.handleIfUnauthorized(this@AddTransactionActivity, it)) {
                    Toast.makeText(this@AddTransactionActivity, ApiErrorParser.parse(it), Toast.LENGTH_SHORT).show()
                }
                binding.btnDelete.isEnabled = true
                binding.btnSave.isEnabled = true
            }
        }
    }

    companion object {
        const val EXTRA_ID = "transaction_id"
        const val EXTRA_TYPE = "type"
        const val EXTRA_CATEGORY = "category"
        const val EXTRA_AMOUNT = "amount"
        const val EXTRA_NOTE = "note"
        const val EXTRA_DATE = "transaction_date"
    }
}
