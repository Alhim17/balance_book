package com.kelas.balancebook.ui.reports

import android.os.Bundle
import android.view.LayoutInflater
import android.view.View
import android.view.ViewGroup
import android.widget.Toast
import androidx.core.content.ContextCompat
import androidx.core.widget.ImageViewCompat
import androidx.fragment.app.Fragment
import androidx.lifecycle.lifecycleScope
import com.kelas.balancebook.R
import com.kelas.balancebook.data.local.SessionManager
import com.kelas.balancebook.data.remote.ApiClient
import com.kelas.balancebook.data.remote.ReportDto
import com.kelas.balancebook.databinding.FragmentReportsBinding
import com.kelas.balancebook.util.ApiErrorParser
import com.kelas.balancebook.util.AuthErrorHandler
import com.kelas.balancebook.util.CurrencyUtils
import kotlinx.coroutines.launch
import java.util.Locale
import kotlin.math.max
import kotlin.math.roundToInt

class ReportsFragment : Fragment() {
    private var currentPeriod: String = "monthly"
    private var latestReport: ReportDto? = null
    private var skipNextResume: Boolean = false


    private var _binding: FragmentReportsBinding? = null
    private val binding get() = _binding!!

    override fun onCreateView(
        inflater: LayoutInflater,
        container: ViewGroup?,
        savedInstanceState: Bundle?
    ): View {
        _binding = FragmentReportsBinding.inflate(inflater, container, false)
        return binding.root
    }

    override fun onViewCreated(view: View, savedInstanceState: Bundle?) {
        super.onViewCreated(view, savedInstanceState)

        skipNextResume = true
        setupPeriodToggle()
        setupClickListeners()
    }

    override fun onResume() {
        super.onResume()
        if (skipNextResume) {
            skipNextResume = false
        } else {
            loadReport()
        }
    }

    private fun setupPeriodToggle() {
        val activeDrawable = ContextCompat.getDrawable(requireContext(), R.drawable.bg_chip_period_active)
        val activeColor = ContextCompat.getColor(requireContext(), R.color.colorPrimary)
        val inactiveColor = ContextCompat.getColor(requireContext(), R.color.colorTextSecondary)

        fun selectPeriod(selected: Int) {
            listOf(binding.btnMonthly, binding.btnQuarterly, binding.btnYearly).forEachIndexed { idx, btn ->
                if (idx == selected) {
                    btn.background = activeDrawable
                    btn.setTextColor(activeColor)
                    btn.elevation = 2f
                } else {
                    btn.background = null
                    btn.setTextColor(inactiveColor)
                    btn.elevation = 0f
                }
            }

            currentPeriod = when (selected) {
                1 -> "quarterly"
                2 -> "yearly"
                else -> "monthly"
            }

            loadReport()
        }

        binding.btnMonthly.setOnClickListener { selectPeriod(0) }
        binding.btnQuarterly.setOnClickListener { selectPeriod(1) }
        binding.btnYearly.setOnClickListener { selectPeriod(2) }

        // Default: Monthly active (juga memicu load pertama).
        selectPeriod(0)
    }

    private fun setupClickListeners() {
        binding.ivBack.setOnClickListener {
            requireActivity().onBackPressedDispatcher.onBackPressed()
        }

        binding.btnCalendar.setOnClickListener {
            Toast.makeText(requireContext(), "Periode: ${currentPeriod.replaceFirstChar { it.uppercase() }}", Toast.LENGTH_SHORT).show()
        }

        binding.tvViewAllCategories.setOnClickListener {
            showAllCategoriesDialog()
        }
    }

    private fun showAllCategoriesDialog() {
        val categories = latestReport?.topCategories.orEmpty().filter { it.amount > 0 }
        if (categories.isEmpty()) {
            Toast.makeText(requireContext(), "Belum ada kategori", Toast.LENGTH_SHORT).show()
            return
        }

        val currency = SessionManager.getUser(requireContext())?.currency
        val message = categories.joinToString("\n") {
            "${it.category}: ${CurrencyUtils.format(it.amount, currency)} (${it.percent.roundToInt()}%)"
        }

        androidx.appcompat.app.AlertDialog.Builder(requireContext())
            .setTitle("Semua Kategori")
            .setMessage(message)
            .setPositiveButton(android.R.string.ok, null)
            .show()
    }

    private fun setProgressWidth(progressView: View, percent: Int) {
        progressView.post {
            val parent = progressView.parent as? View ?: return@post
            val params = progressView.layoutParams
            params.width = (parent.width * percent / 100)
            progressView.layoutParams = params
        }
    }

    private fun loadReport() {
        viewLifecycleOwner.lifecycleScope.launch {
            runCatching {
                val report = ApiClient.service(requireContext()).reportOverview(currentPeriod).report
                latestReport = report
                val currency = SessionManager.getUser(requireContext())?.currency

                binding.tvMonthlyExpensesAmount.text = CurrencyUtils.format(report.monthlyExpenses, currency)
                renderExpenseChange(report)

                binding.tvIncomeAmount.text = CurrencyUtils.format(report.income, currency)
                binding.tvExpensesBarAmount.text = CurrencyUtils.format(report.expenses, currency)
                binding.tvSavingsAmount.text = CurrencyUtils.format(report.savings, currency)
                binding.tvNetCashFlow.text = CurrencyUtils.format(report.netCashFlow, currency)
                binding.tvNetCashFlow.setTextColor(
                    ContextCompat.getColor(
                        requireContext(),
                        if (report.netCashFlow >= 0) R.color.colorIncome else R.color.colorExpense
                    )
                )

                bindTopCategories(report, currency)

                bindMonthlyChart(report)
                bindIncomeExpenseBars(report)
            }.onFailure {
                if (!AuthErrorHandler.handleIfUnauthorized(requireContext(), it)) {
                    Toast.makeText(requireContext(), ApiErrorParser.parse(it), Toast.LENGTH_SHORT).show()
                }
            }
        }
    }

    /** Tampilkan perubahan pengeluaran dengan tanda +/-, ikon, dan warna badge dinamis. */
    private fun renderExpenseChange(report: ReportDto) {
        val percent = report.expenseChangePercent
        val badge = binding.badgeExpenseChange
        val icon = binding.ivExpenseChangeIcon

        when {
            percent == null || report.expenseChangeIsNew -> {
                badge.setBackgroundResource(R.drawable.bg_rounded_primary_light)
                icon.setImageResource(R.drawable.ic_insights)
                ImageViewCompat.setImageTintList(
                    icon,
                    ContextCompat.getColorStateList(requireContext(), R.color.colorPrimary)
                )
                binding.tvExpenseChange.text = "Baru"
                binding.tvExpenseChange.setTextColor(
                    ContextCompat.getColor(requireContext(), R.color.colorPrimary)
                )
            }
            percent > 0 -> {
                badge.setBackgroundResource(R.drawable.bg_badge_red)
                icon.setImageResource(R.drawable.ic_trending_up_real)
                ImageViewCompat.setImageTintList(
                    icon,
                    ContextCompat.getColorStateList(requireContext(), R.color.colorDanger)
                )
                binding.tvExpenseChange.text = "+${percent}%"
                binding.tvExpenseChange.setTextColor(
                    ContextCompat.getColor(requireContext(), R.color.colorDanger)
                )
            }
            percent < 0 -> {
                badge.setBackgroundResource(R.drawable.bg_rounded_income)
                icon.setImageResource(R.drawable.ic_trending_down)
                ImageViewCompat.setImageTintList(
                    icon,
                    ContextCompat.getColorStateList(requireContext(), R.color.colorIncome)
                )
                binding.tvExpenseChange.text = "${percent}%"
                binding.tvExpenseChange.setTextColor(
                    ContextCompat.getColor(requireContext(), R.color.colorIncome)
                )
            }
            else -> {
                badge.setBackgroundResource(R.drawable.bg_rounded_primary_light)
                icon.setImageResource(R.drawable.ic_trending_up_real)
                ImageViewCompat.setImageTintList(
                    icon,
                    ContextCompat.getColorStateList(requireContext(), R.color.colorTextSecondary)
                )
                binding.tvExpenseChange.text = "0%"
                binding.tvExpenseChange.setTextColor(
                    ContextCompat.getColor(requireContext(), R.color.colorTextSecondary)
                )
            }
        }
    }

    /**
     * Grafik generik dari `report.timeline` (server sudah menyusun bucket sesuai periode:
     * monthly -> 6 bulan, quarterly -> 4 kuartal, yearly -> 12 bulan).
     */
    private fun bindMonthlyChart(report: ReportDto) {
        val timeline = report.timeline
        val points = timeline.map { it.amount }
        binding.viewLineChart.setData(points)

        val rawLabels = timeline.map { point ->
            point.label ?: point.monthKey.takeLast(2)
        }

        val displayLabels: List<String> = when {
            rawLabels.size == 12 -> listOf(0, 2, 4, 6, 8, 11).map { rawLabels[it] }
            else -> rawLabels
        }

        val labelViews = listOf(
            binding.tvMonthLabel1,
            binding.tvMonthLabel2,
            binding.tvMonthLabel3,
            binding.tvMonthLabel4,
            binding.tvMonthLabel5,
            binding.tvMonthLabel6,
        )
        labelViews.forEachIndexed { index, view ->
            val label = displayLabels.getOrNull(index)
            if (label == null) {
                view.visibility = View.GONE
                view.text = ""
            } else {
                view.visibility = View.VISIBLE
                view.text = label
            }
        }
    }

    private fun bindIncomeExpenseBars(report: ReportDto) {
        val maxValue = max(max(report.income, report.expenses), max(report.savings, 1.0))

        val minDp = 24f
        val maxDp = 144f

        fun scaledHeight(value: Double): Int {
            val ratio = (value / maxValue).toFloat().coerceIn(0f, 1f)
            val dp = minDp + ((maxDp - minDp) * ratio)
            return dpToPx(dp)
        }

        setViewHeight(binding.barIncome, scaledHeight(report.income))
        setViewHeight(binding.barExpenses, scaledHeight(report.expenses))
        setViewHeight(binding.barSavings, scaledHeight(report.savings))

        val fixedGap = dpToPx(12f)
        setViewHeight(binding.spaceIncome, fixedGap)
        setViewHeight(binding.spaceExpenses, fixedGap)
        setViewHeight(binding.spaceSavings, fixedGap)
    }

    private fun bindTopCategories(report: ReportDto, currency: String?) {
        val sorted = report.topCategories.filter { it.amount > 0 }.sortedByDescending { it.amount }
        val topThree = sorted.take(3)

        val topThreeSum = topThree.sumOf { it.amount }
        val totalExpense = report.expenses.coerceAtLeast(0.0)
        val otherAmount = (totalExpense - topThreeSum).coerceAtLeast(0.0)
        val otherPercent = if (totalExpense > 0) (otherAmount / totalExpense) * 100.0 else 0.0

        binding.cardTopCategoriesEmpty.visibility = if (sorted.isEmpty()) View.VISIBLE else View.GONE

        val cards = listOf(
            binding.cardCategory1,
            binding.cardCategory2,
            binding.cardCategory3,
        )
        val rows = listOf(
            Triple(binding.tvHousingCategory, binding.tvHousingAmount, binding.progressHousing),
            Triple(binding.tvFoodCategory, binding.tvFoodAmount, binding.progressFood),
            Triple(binding.tvTransportCategory, binding.tvTransportAmount, binding.progressTransport),
        )
        val iconViews = listOf(
            binding.ivHousingCategoryIcon,
            binding.ivFoodCategoryIcon,
            binding.ivTransportCategoryIcon,
        )
        val percentViews = listOf(
            binding.tvHousingPercent,
            binding.tvFoodPercent,
            binding.tvTransportPercent,
        )

        rows.forEachIndexed { index, (categoryView, amountView, progressView) ->
            val item = topThree.getOrNull(index)
            if (item == null) {
                cards[index].visibility = View.GONE
                categoryView.text = ""
                amountView.text = ""
                percentViews[index].text = ""
                setProgressWidth(progressView, 0)
                iconViews[index].setImageResource(R.drawable.ic_category)
            } else {
                cards[index].visibility = View.VISIBLE
                categoryView.text = item.category
                amountView.text = CurrencyUtils.format(item.amount, currency)
                percentViews[index].text = "${item.percent.roundToInt()}% dari total pengeluaran"
                setProgressWidth(progressView, item.percent.roundToInt().coerceIn(0, 100))
                applyCategoryIcon(iconViews[index], item.category)
            }
        }

        if (otherAmount > 0.0) {
            binding.cardCategory4.visibility = View.VISIBLE
            binding.tvEntertainmentCategory.text = "Lainnya"
            binding.tvEntertainmentCatAmount.text = CurrencyUtils.format(otherAmount, currency)
            binding.tvEntertainmentPercent.text = "${otherPercent.roundToInt()}% dari total pengeluaran"
            applyCategoryIcon(binding.ivEntertainmentCategoryIcon, "Lainnya")
            setProgressWidth(binding.progressEntertainmentCat, otherPercent.roundToInt().coerceIn(0, 100))
        } else {
            binding.cardCategory4.visibility = View.GONE
        }
    }

    private fun applyCategoryIcon(imageView: android.widget.ImageView, category: String) {
        val lower = category.lowercase(Locale.getDefault())

        val iconRes = when {
            lower.contains("food") || lower.contains("dining") || lower.contains("makan") -> R.drawable.ic_restaurant
            lower.contains("transport") || lower.contains("travel") || lower.contains("perjalanan") -> R.drawable.ic_directions_car
            lower.contains("bill") || lower.contains("utility") || lower.contains("tagihan") || lower.contains("utilitas") || lower.contains("housing") || lower.contains("sewa") -> R.drawable.ic_home_fill
            lower.contains("entertain") || lower.contains("movie") || lower.contains("theater") || lower.contains("hiburan") -> R.drawable.ic_theater
            lower.contains("shop") || lower.contains("belanja") -> R.drawable.ic_shopping_cart
            lower.contains("health") || lower.contains("kesehatan") -> R.drawable.ic_redeem
            lower.contains("other") || lower.contains("lainnya") || lower == "-" -> R.drawable.ic_redeem
            else -> R.drawable.ic_category
        }

        val (bgRes, tintRes) = when {
            lower.contains("food") || lower.contains("dining") || lower.contains("makan") -> R.drawable.bg_rounded_orange to R.color.colorOrange
            lower.contains("transport") || lower.contains("travel") || lower.contains("perjalanan") -> R.drawable.bg_rounded_blue to R.color.colorBlue
            lower.contains("bill") || lower.contains("utility") || lower.contains("tagihan") || lower.contains("utilitas") || lower.contains("housing") || lower.contains("sewa") -> R.drawable.bg_rounded_indigo to R.color.colorIndigo
            lower.contains("entertain") || lower.contains("movie") || lower.contains("theater") || lower.contains("hiburan") -> R.drawable.bg_rounded_purple to R.color.colorPurple
            lower.contains("other") || lower.contains("lainnya") || lower == "-" -> R.drawable.bg_rounded_purple to R.color.colorPurple
            else -> R.drawable.bg_rounded_primary_light to R.color.colorPrimary
        }

        imageView.setBackgroundResource(bgRes)
        imageView.setImageResource(iconRes)
        ImageViewCompat.setImageTintList(
            imageView,
            ContextCompat.getColorStateList(requireContext(), tintRes)
        )
    }

    private fun setViewHeight(view: View, heightPx: Int) {
        val params = view.layoutParams
        params.height = heightPx
        view.layoutParams = params
    }

    private fun dpToPx(dp: Float): Int {
        return (dp * resources.displayMetrics.density).roundToInt()
    }

    override fun onDestroyView() {
        super.onDestroyView()
        _binding = null
    }
}
