package com.kelas.balancebook.ui.dashboard

import android.content.Intent
import android.os.Bundle
import android.view.LayoutInflater
import android.view.View
import android.view.ViewGroup
import android.widget.Toast
import androidx.core.content.ContextCompat
import androidx.fragment.app.Fragment
import androidx.lifecycle.lifecycleScope
import androidx.navigation.fragment.findNavController
import androidx.recyclerview.widget.LinearLayoutManager
import com.google.android.material.dialog.MaterialAlertDialogBuilder
import com.kelas.balancebook.AddTransactionActivity
import com.kelas.balancebook.R
import com.kelas.balancebook.adapter.TransactionAdapter
import com.kelas.balancebook.data.local.SessionManager
import com.kelas.balancebook.data.remote.ApiClient
import com.kelas.balancebook.data.remote.DashboardSummaryDto
import com.kelas.balancebook.data.remote.TopCategoryDto
import com.kelas.balancebook.databinding.FragmentDashboardBinding
import com.kelas.balancebook.model.Transaction
import com.kelas.balancebook.util.ApiErrorParser
import com.kelas.balancebook.util.AuthErrorHandler
import com.kelas.balancebook.util.CurrencyUtils
import com.kelas.balancebook.util.TransactionUiMapper
import kotlinx.coroutines.async
import kotlinx.coroutines.launch
import kotlinx.coroutines.supervisorScope
import kotlin.math.roundToInt

class DashboardFragment : Fragment() {

    private var _binding: FragmentDashboardBinding? = null
    private val binding get() = _binding!!

    private lateinit var adapter: TransactionAdapter
    private var latestSummary: DashboardSummaryDto? = null

    override fun onCreateView(
        inflater: LayoutInflater,
        container: ViewGroup?,
        savedInstanceState: Bundle?
    ): View {
        _binding = FragmentDashboardBinding.inflate(inflater, container, false)
        return binding.root
    }

    override fun onViewCreated(view: View, savedInstanceState: Bundle?) {
        super.onViewCreated(view, savedInstanceState)

        binding.rvRecentTransactions.layoutManager = LinearLayoutManager(requireContext())
        adapter = TransactionAdapter(emptyList()) { transaction ->
            openEditTransaction(transaction)
        }
        binding.rvRecentTransactions.adapter = adapter

        updateGreeting()

        binding.btnDashboardInsight.setOnClickListener {
            showQuickInsightDialog()
        }

        binding.tvSeeAll.setOnClickListener {
            findNavController().navigate(R.id.historyFragment)
        }

        binding.tvSeeDetails.setOnClickListener {
            findNavController().navigate(R.id.reportsFragment)
        }

        binding.btnAddIncome.setOnClickListener {
            val intent = Intent(requireContext(), AddTransactionActivity::class.java)
            intent.putExtra("type", "income")
            startActivity(intent)
        }

        binding.btnAddExpense.setOnClickListener {
            val intent = Intent(requireContext(), AddTransactionActivity::class.java)
            intent.putExtra("type", "expense")
            startActivity(intent)
        }
    }

    override fun onResume() {
        super.onResume()
        updateGreeting()
        loadDashboard()
    }

    private fun updateGreeting() {
        val ctx = context ?: return
        val fullName = SessionManager.getUser(ctx)?.name?.trim().orEmpty()
        val firstName = fullName.split(" ").firstOrNull().orEmpty()
        binding.tvGreeting.text = if (firstName.isNotEmpty()) {
            "Halo, $firstName"
        } else {
            "Selamat Datang"
        }
    }

    private fun openEditTransaction(transaction: Transaction) {
        val intent = Intent(requireContext(), AddTransactionActivity::class.java).apply {
            putExtra(AddTransactionActivity.EXTRA_ID, transaction.id.toLong())
            putExtra(AddTransactionActivity.EXTRA_TYPE, if (transaction.isIncome) "income" else "expense")
            putExtra(AddTransactionActivity.EXTRA_CATEGORY, transaction.category)
            putExtra(AddTransactionActivity.EXTRA_AMOUNT, transaction.amount.toDouble())
            putExtra(AddTransactionActivity.EXTRA_NOTE, transaction.note)
            putExtra(AddTransactionActivity.EXTRA_DATE, transaction.dateIso)
        }
        startActivity(intent)
    }

    private fun showQuickInsightDialog() {
        val summary = latestSummary
        val currency = SessionManager.getUser(requireContext())?.currency
        val message = if (summary == null) {
            "Data ringkasan bulan ini sedang dimuat atau belum tersedia."
        } else {
            val topCat = summary.topCategories.maxByOrNull { it.amount }
            val topLine = if (topCat != null && topCat.amount > 0) {
                "Pengeluaran tertinggi: ${topCat.category} (${topCat.percent}%)"
            } else {
                "Belum ada pengeluaran tercatat bulan ini."
            }
            "Pemasukan bulan ini: ${CurrencyUtils.format(summary.monthIncome, currency)}\n" +
                "Pengeluaran bulan ini: ${CurrencyUtils.format(summary.monthExpense, currency)}\n" +
                "Tabungan bersih: ${CurrencyUtils.format(summary.monthSavings, currency)}\n\n" +
                topLine
        }

        MaterialAlertDialogBuilder(requireContext())
            .setTitle("Ringkasan Keuangan")
            .setMessage(message)
            .setPositiveButton("Lihat Laporan") { _, _ ->
                findNavController().navigate(R.id.reportsFragment)
            }
            .setNegativeButton("Tutup", null)
            .show()
    }

    private fun loadDashboard() {
        viewLifecycleOwner.lifecycleScope.launch {
            val context = context ?: return@launch
            val api = runCatching { ApiClient.service(context) }.getOrNull()
            if (api == null) {
                Toast.makeText(context, "Gagal memuat dashboard", Toast.LENGTH_SHORT).show()
                return@launch
            }

            // supervisorScope + runCatching per request: kegagalan satu request
            // (mis. server mati / tidak ada koneksi) TIDAK boleh mematikan proses.
            val (summaryResult, recentResult) = supervisorScope {
                val summaryDeferred = async { runCatching { api.dashboardSummary().summary } }
                val recentDeferred = async { runCatching { api.recentTransactions(5).transactions } }
                summaryDeferred.await() to recentDeferred.await()
            }

            val summary = summaryResult.getOrNull()
            val recent = recentResult.getOrNull().orEmpty()
            val currency = SessionManager.getUser(context)?.currency

            if (summary != null) {
                latestSummary = summary
                binding.tvBalance.text = CurrencyUtils.format(summary.currentBalance, currency)
                binding.tvMonthIncome.text = CurrencyUtils.format(summary.monthIncome, currency)
                binding.tvMonthExpense.text = CurrencyUtils.format(summary.monthExpense, currency)
                binding.tvMonthSavings.text = CurrencyUtils.format(summary.monthSavings, currency)
                binding.tvMonthSavings.setTextColor(
                    ContextCompat.getColor(
                        context,
                        if (summary.monthSavings >= 0) R.color.colorBalanceAccent else R.color.colorExpense
                    )
                )
                binding.tvChartTotal.text = CurrencyUtils.format(summary.chartTotal, currency)
                renderHeroStatus(summary)
                renderExpenseBreakdown(summary.topCategories)
            }

            if (recentResult.isSuccess) {
                val mapped = recent.map { TransactionUiMapper.map(it) }
                adapter.updateData(mapped)
                binding.layoutRecentEmpty.visibility = if (mapped.isEmpty()) View.VISIBLE else View.GONE
                binding.rvRecentTransactions.visibility = if (mapped.isEmpty()) View.GONE else View.VISIBLE
            }

            val failure = summaryResult.exceptionOrNull() ?: recentResult.exceptionOrNull()
            if (failure != null) {
                if (!AuthErrorHandler.handleIfUnauthorized(context, failure)) {
                    val message = if (ApiErrorParser.isConnectionError(failure)) {
                        ApiErrorParser.CONNECTION_ERROR_MESSAGE
                    } else {
                        "Gagal memuat dashboard"
                    }
                    Toast.makeText(context, message, Toast.LENGTH_LONG).show()
                }
            }
        }
    }

    private fun renderHeroStatus(summary: DashboardSummaryDto) {
        when {
            summary.monthIncome <= 0 && summary.monthExpense <= 0 -> {
                binding.tvHeroTrend.text = "Mulai catat transaksi bulan ini"
                binding.ivHeroTrend.setImageResource(R.drawable.ic_insights)
            }
            summary.monthSavings >= 0 && summary.monthIncome > 0 -> {
                val rate = ((summary.monthSavings / summary.monthIncome) * 100.0).roundToInt().coerceIn(0, 100)
                binding.tvHeroTrend.text = "Surplus • Hemat ${rate}% bulan ini"
                binding.ivHeroTrend.setImageResource(R.drawable.ic_trending_up_real)
            }
            else -> {
                binding.tvHeroTrend.text = "Pengeluaran melebihi pemasukan bulan ini"
                binding.ivHeroTrend.setImageResource(R.drawable.ic_trending_down)
            }
        }
    }

    private fun renderExpenseBreakdown(topCategories: List<TopCategoryDto>) {
        // Pakai `percent` dari server (jangan hitung ulang agar konsisten 1-desimal).
        val items = topCategories.filter { it.amount > 0 }.sortedByDescending { it.amount }.take(4)

        val rows = listOf(
            binding.rowLegend1,
            binding.rowLegend2,
            binding.rowLegend3,
            binding.rowLegend4,
        )
        val categoryViews = listOf(
            binding.tvLegendCategory1,
            binding.tvLegendCategory2,
            binding.tvLegendCategory3,
            binding.tvLegendCategory4,
        )
        val percentViews = listOf(
            binding.tvLegendPercent1,
            binding.tvLegendPercent2,
            binding.tvLegendPercent3,
            binding.tvLegendPercent4,
        )
        val segments = listOf(
            binding.chartSegment1,
            binding.chartSegment2,
            binding.chartSegment3,
            binding.chartSegment4,
        )

        binding.tvExpenseEmpty.visibility = if (items.isEmpty()) View.VISIBLE else View.GONE

        val percents = IntArray(4)
        categoryViews.forEachIndexed { index, view ->
            val item = items.getOrNull(index)
            if (item == null) {
                rows[index].visibility = View.GONE
                view.text = ""
                percentViews[index].text = ""
                segments[index].progress = 0
            } else {
                rows[index].visibility = View.VISIBLE
                val percent = item.percent.roundToInt().coerceIn(0, 100)
                percents[index] = percent
                view.text = item.category
                percentViews[index].text = "${item.percent}%"
                segments[index].progress = percent
            }
        }

        segments[0].rotation = 0f
        segments[1].rotation = percents[0] * 3.6f
        segments[2].rotation = (percents[0] + percents[1]) * 3.6f
        segments[3].rotation = (percents[0] + percents[1] + percents[2]) * 3.6f
    }

    override fun onDestroyView() {
        super.onDestroyView()
        _binding = null
    }
}
