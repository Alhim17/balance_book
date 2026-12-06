package com.kelas.balancebook.ui.reports

import android.content.Context
import android.graphics.Canvas
import android.graphics.Color
import android.graphics.DashPathEffect
import android.graphics.LinearGradient
import android.graphics.Paint
import android.graphics.Path
import android.graphics.PointF
import android.graphics.Shader
import android.util.AttributeSet
import android.view.View
import androidx.core.content.ContextCompat
import com.kelas.balancebook.R
import kotlin.math.max

class SimpleLineChartView @JvmOverloads constructor(
    context: Context,
    attrs: AttributeSet? = null,
    defStyleAttr: Int = 0
) : View(context, attrs, defStyleAttr) {

    private val primaryColor = ContextCompat.getColor(context, R.color.colorPrimary)
    private val surfaceColor = ContextCompat.getColor(context, R.color.colorSurface)
    private val dividerColor = ContextCompat.getColor(context, R.color.colorDivider)

    private val linePaint = Paint(Paint.ANTI_ALIAS_FLAG).apply {
        color = primaryColor
        strokeWidth = dp(2.75f)
        style = Paint.Style.STROKE
        strokeCap = Paint.Cap.ROUND
        strokeJoin = Paint.Join.ROUND
    }

    private val pointPaint = Paint(Paint.ANTI_ALIAS_FLAG).apply {
        color = primaryColor
        style = Paint.Style.FILL
    }

    private val pointRingPaint = Paint(Paint.ANTI_ALIAS_FLAG).apply {
        color = surfaceColor
        style = Paint.Style.FILL
    }

    private val pointHaloPaint = Paint(Paint.ANTI_ALIAS_FLAG).apply {
        color = Color.argb(48, Color.red(primaryColor), Color.green(primaryColor), Color.blue(primaryColor))
        style = Paint.Style.FILL
    }

    private val areaPaint = Paint(Paint.ANTI_ALIAS_FLAG).apply {
        style = Paint.Style.FILL
    }

    private val gridPaint = Paint(Paint.ANTI_ALIAS_FLAG).apply {
        color = dividerColor
        strokeWidth = dp(1f)
        style = Paint.Style.STROKE
        pathEffect = DashPathEffect(floatArrayOf(dp(4f), dp(4f)), 0f)
    }

    private var values: List<Double> = emptyList()

    fun setData(input: List<Double>) {
        values = input
        invalidate()
    }

    override fun onDraw(canvas: Canvas) {
        super.onDraw(canvas)

        val data = if (values.isEmpty()) listOf(0.0, 0.0, 0.0, 0.0, 0.0, 0.0) else values
        if (data.size < 2) return

        val left = paddingLeft + dp(8f)
        val right = width - paddingRight - dp(8f)
        val top = paddingTop + dp(10f)
        val bottom = height - paddingBottom - dp(10f)
        val chartWidth = right - left
        val chartHeight = bottom - top
        if (chartWidth <= 0f || chartHeight <= 0f) return

        val maxValue = max(data.maxOrNull() ?: 0.0, 1.0)
        val count = data.size
        val stepX = chartWidth / (count - 1)

        // Subtle horizontal guide lines
        canvas.drawLine(left, top, right, top, gridPaint)
        canvas.drawLine(left, top + chartHeight / 2f, right, top + chartHeight / 2f, gridPaint)
        canvas.drawLine(left, bottom, right, bottom, gridPaint)

        val points = data.mapIndexed { index, value ->
            val x = left + (stepX * index)
            val ratio = (value / maxValue).toFloat().coerceIn(0f, 1f)
            val y = bottom - (ratio * chartHeight)
            PointF(x, y)
        }

        val linePath = Path()
        val fillPath = Path()

        linePath.moveTo(points.first().x, points.first().y)
        fillPath.moveTo(points.first().x, bottom)
        fillPath.lineTo(points.first().x, points.first().y)

        for (i in 0 until points.size - 1) {
            val p0 = points[i]
            val p1 = points[i + 1]
            val midX = (p0.x + p1.x) / 2f
            linePath.cubicTo(midX, p0.y, midX, p1.y, p1.x, p1.y)
            fillPath.cubicTo(midX, p0.y, midX, p1.y, p1.x, p1.y)
        }

        fillPath.lineTo(points.last().x, bottom)
        fillPath.close()

        areaPaint.shader = LinearGradient(
            0f,
            top,
            0f,
            bottom,
            intArrayOf(
                Color.argb(72, Color.red(primaryColor), Color.green(primaryColor), Color.blue(primaryColor)),
                Color.argb(0, Color.red(primaryColor), Color.green(primaryColor), Color.blue(primaryColor))
            ),
            null,
            Shader.TileMode.CLAMP
        )

        canvas.drawPath(fillPath, areaPaint)
        canvas.drawPath(linePath, linePaint)

        points.forEachIndexed { index, pt ->
            if (index == points.lastIndex) {
                canvas.drawCircle(pt.x, pt.y, dp(7f), pointHaloPaint)
                canvas.drawCircle(pt.x, pt.y, dp(4.5f), pointRingPaint)
                canvas.drawCircle(pt.x, pt.y, dp(3.2f), pointPaint)
            } else {
                canvas.drawCircle(pt.x, pt.y, dp(3.5f), pointRingPaint)
                canvas.drawCircle(pt.x, pt.y, dp(2.3f), pointPaint)
            }
        }
    }

    private fun dp(value: Float): Float = value * resources.displayMetrics.density
}
