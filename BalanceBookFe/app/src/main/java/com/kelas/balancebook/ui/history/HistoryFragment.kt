package com.kelas.balancebook.ui.history

import android.app.Activity
import android.app.DatePickerDialog
import android.content.Intent
import android.os.Bundle
import android.text.Editable
import android.text.TextWatcher
import android.view.LayoutInflater
import android.view.View
import android.view.ViewGroup
import android.widget.PopupMenu
import android.widget.Toast
import androidx.activity.result.contract.ActivityResultContracts
import androidx.core.content.ContextCompat
import androidx.lifecycle.lifecycleScope
import androidx.fragment.app.Fragment
import androidx.recyclerview.widget.LinearLayoutManager
import androidx.recyclerview.widget.RecyclerView
import com.google.android.material.button.MaterialButton
import com.kelas.balancebook.AddTransactionActivity
import com.kelas.balancebook.R
import com.kelas.balancebook.adapter.TransactionAdapter
import com.kelas.balancebook.data.remote.ApiClient
import com.kelas.balancebook.databinding.FragmentHistoryBinding
import com.kelas.balancebook.model.Transaction
import com.kelas.balancebook.util.ApiErrorParser
import com.kelas.balancebook.util.AuthErrorHandler
import com.kelas.balancebook.util.TransactionUiMapper
import kotlinx.coroutines.Job
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch
import java.text.SimpleDateFormat
import java.util.Calendar
import java.util.Locale

class HistoryFragment : Fragment() {

    private var _binding: FragmentHistoryBinding? = null
    private val binding get() = _binding!!

    private lateinit var adapter: TransactionAdapter
    private var typeFilter: String? = null
    private var categoryFilter: String? = null
    private var fromDateFilter: String? = null
    private var toDateFilter: String? = null

    private var searchJob: Job? = null
    private var currentPage = 1
    private var lastPage = 1
    private var totalItems = 0
    private var isLoadingMore = false
    private val loadedItems = mutableListOf<Transaction>()

    private val editLauncher = registerForActivityResult(
        ActivityResultContracts.StartActivityForResult()
    ) { result ->
        if (result.resultCode == Activity.RESULT_OK) loadTransactions()
    }

    override fun onCreateView(
        inflater: LayoutInflater,
        container: ViewGroup?,
        savedInstanceState: Bundle?
    ): View {
        _binding = FragmentHistoryBinding.inflate(inflater, container, false)
        return binding.root
    }

    override fun onViewCreated(view: View, savedInstanceState: Bundle?) {
        super.onViewCreated(view, savedInstanceState)

        adapter = TransactionAdapter(emptyList()) { transaction ->
            openEdit(transaction)
        }
        val layoutManager = LinearLayoutManager(requireContext())
        binding.rvTransactions.layoutManager = layoutManager
        binding.rvTransactions.adapter = adapter
        binding.rvTransactions.addOnScrollListener(object : RecyclerView.OnScrollListener() {
            override fun onScrolled(recyclerView: RecyclerView, dx: Int, dy: Int) {
                if (dy <= 0 || isLoadingMore || currentPage >= lastPage) return
                val totalCount = layoutManager.itemCount
                val lastVisible = layoutManager.findLastVisibleItemPosition()
                if (lastVisible >= totalCount - 5) {
                    loadTransactions(page = currentPage + 1)
                }
            }
        })

        updateUi(emptyList())

        binding.etSearch.addTextChangedListener(object : TextWatcher {
            override fun beforeTextChanged(s: CharSequence?, start: Int, count: Int, after: Int) {}
            override fun onTextChanged(s: CharSequence?, start: Int, before: Int, count: Int) {
                scheduleServerSearch(s?.toString().orEmpty())
            }
            override fun afterTextChanged(s: Editable?) {}
        })

        binding.chipDate.setOnClickListener { pickFromDate() }
        binding.chipDateTo.setOnClickListener { pickToDate() }
        binding.chipCategory.setOnClickListener { showCategoryMenu() }
        binding.chipType.setOnClickListener { showTypeMenu() }
        binding.chipMore.setOnClickListener { resetAllFilters() }
        binding.ivMoreOptions.setOnClickListener { resetAllFilters() }
    }

    override fun onResume() {
        super.onResume()
        loadTransactions()
    }

    /** Debounce pencarian lalu kirim ke server (bukan filter lokal di memori). */
    private fun scheduleServerSearch(query: String) {
        searchJob?.cancel()
        searchJob = viewLifecycleOwner.lifecycleScope.launch {
            delay(300)
            loadTransactions()
        }
    }

    private fun pickFromDate() {
        val cal = Calendar.getInstance()
        DatePickerDialog(
            requireContext(),
            R.style.Theme_BalanceBook_DatePickerDialog,
            { _, year, month, day ->
                val picked = Calendar.getInstance()
                picked.set(year, month, day)
                fromDateFilter = SimpleDateFormat("yyyy-MM-dd", Locale.getDefault()).format(picked.time)
                loadTransactions()
            },
            cal.get(Calendar.YEAR),
            cal.get(Calendar.MONTH),
            cal.get(Calendar.DAY_OF_MONTH)
        ).show()
    }

    private fun pickToDate() {
        val cal = Calendar.getInstance()
        DatePickerDialog(
            requireContext(),
            R.style.Theme_BalanceBook_DatePickerDialog,
            { _, year, month, day ->
                val picked = Calendar.getInstance()
                picked.set(year, month, day)
                toDateFilter = SimpleDateFormat("yyyy-MM-dd", Locale.getDefault()).format(picked.time)
                loadTransactions()
            },
            cal.get(Calendar.YEAR),
            cal.get(Calendar.MONTH),
            cal.get(Calendar.DAY_OF_MONTH)
        ).show()
    }

    private fun showTypeMenu() {
        val popup = PopupMenu(requireContext(), binding.chipType)
        popup.menu.add("Semua")
        popup.menu.add("Pemasukan")
        popup.menu.add("Pengeluaran")
        popup.setOnMenuItemClickListener {
            typeFilter = when (it.title.toString()) {
                "Pemasukan" -> "income"
                "Pengeluaran" -> "expense"
                else -> null
            }
            loadTransactions()
            true
        }
        popup.show()
    }

    private fun resetAllFilters() {
        typeFilter = null
        categoryFilter = null
        fromDateFilter = null
        toDateFilter = null
        binding.etSearch.setText("")
        loadTransactions()
        Toast.makeText(requireContext(), "Filter direset", Toast.LENGTH_SHORT).show()
    }

    private fun openEdit(transaction: Transaction) {
        val intent = Intent(requireContext(), AddTransactionActivity::class.java).apply {
            putExtra(AddTransactionActivity.EXTRA_ID, transaction.id.toLong())
            putExtra(AddTransactionActivity.EXTRA_TYPE, if (transaction.isIncome) "income" else "expense")
            putExtra(AddTransactionActivity.EXTRA_CATEGORY, transaction.category)
            putExtra(AddTransactionActivity.EXTRA_AMOUNT, transaction.amount)
            putExtra(AddTransactionActivity.EXTRA_NOTE, transaction.note)
            putExtra(AddTransactionActivity.EXTRA_DATE, transaction.dateIso)
        }
        editLauncher.launch(intent)
    }

    private fun loadTransactions(page: Int = 1) {
        if (page > 1 && isLoadingMore) return
        if (page > 1) isLoadingMore = true

        viewLifecycleOwner.lifecycleScope.launch {
            runCatching {
                val search = binding.etSearch.text?.toString()?.trim().orEmpty()

                val options = linkedMapOf<String, String>()
                if (search.isNotEmpty()) options["search"] = search
                typeFilter?.let { options["type"] = it }
                categoryFilter?.let { options["category"] = it }
                fromDateFilter?.let { options["from"] = it }
                toDateFilter?.let { options["to"] = it }
                options["page"] = page.toString()
                options["per_page"] = "30"

                val response = ApiClient.service(requireContext()).transactions(options)
                val mapped = response.transactions.map { TransactionUiMapper.map(it) }

                if (page == 1) loadedItems.clear()
                loadedItems.addAll(mapped)

                val meta = response.meta
                currentPage = meta?.page ?: page
                lastPage = meta?.lastPage ?: page
                totalItems = meta?.total ?: loadedItems.size

                updateUi(loadedItems.toList())
                renderFilterChips()
            }.onFailure {
                if (!AuthErrorHandler.handleIfUnauthorized(requireContext(), it)) {
                    Toast.makeText(requireContext(), ApiErrorParser.parse(it), Toast.LENGTH_SHORT).show()
                }
            }
            isLoadingMore = false
        }
    }

    private fun renderFilterChips() {
        applyChipState(
            chip = binding.chipDate,
            active = fromDateFilter != null,
            label = if (fromDateFilter != null) ">= $fromDateFilter" else getString(R.string.filter_date)
        )
        applyChipState(
            chip = binding.chipDateTo,
            active = toDateFilter != null,
            label = if (toDateFilter != null) "<= $toDateFilter" else getString(R.string.filter_date_to)
        )
        applyChipState(
            chip = binding.chipCategory,
            active = categoryFilter != null,
            label = categoryFilter ?: getString(R.string.filter_category)
        )
        applyChipState(
            chip = binding.chipType,
            active = typeFilter != null,
            label = when (typeFilter) {
                "income" -> "Pemasukan"
                "expense" -> "Pengeluaran"
                else -> getString(R.string.filter_type)
            }
        )
    }

    private fun applyChipState(chip: MaterialButton, active: Boolean, label: String) {
        chip.text = label
        if (active) {
            chip.backgroundTintList = ContextCompat.getColorStateList(requireContext(), R.color.colorPrimaryDark)
            chip.strokeColor = ContextCompat.getColorStateList(requireContext(), R.color.colorPrimaryDark)
            chip.setTextColor(ContextCompat.getColor(requireContext(), android.R.color.white))
            chip.iconTint = ContextCompat.getColorStateList(requireContext(), android.R.color.white)
        } else {
            chip.backgroundTintList = ContextCompat.getColorStateList(requireContext(), R.color.colorSurface)
            chip.strokeColor = ContextCompat.getColorStateList(requireContext(), R.color.colorChipInactiveStroke)
            chip.setTextColor(ContextCompat.getColor(requireContext(), R.color.colorTextSecondary))
            chip.iconTint = ContextCompat.getColorStateList(requireContext(), R.color.colorTextSecondary)
        }
    }

    private fun updateUi(items: List<Transaction>) {
        adapter.updateData(items)
        binding.layoutEmpty.visibility = if (items.isEmpty()) View.VISIBLE else View.GONE
        binding.rvTransactions.visibility = if (items.isEmpty()) View.GONE else View.VISIBLE
        binding.tvHistorySummary.text = if (items.isEmpty()) {
            "Tidak ada transaksi cocok"
        } else {
            val totalLabel = if (totalItems > items.size) " dari $totalItems" else ""
            "Menampilkan ${items.size}$totalLabel transaksi · ketuk untuk edit"
        }
    }

    private fun showCategoryMenu() {
        viewLifecycleOwner.lifecycleScope.launch {
            val categories = runCatching {
                ApiClient.service(requireContext()).transactionCategories().categories
            }.getOrDefault(emptyList())

            val popup = PopupMenu(requireContext(), binding.chipCategory)
            popup.menu.add("Semua")
            categories.forEach { popup.menu.add(it) }
            popup.setOnMenuItemClickListener {
                categoryFilter = if (it.title == "Semua") null else it.title.toString()
                loadTransactions()
                true
            }
            popup.show()
        }
    }

    override fun onDestroyView() {
        super.onDestroyView()
        _binding = null
    }
}
