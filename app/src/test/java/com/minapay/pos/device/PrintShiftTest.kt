package com.minapay.pos.device

import org.junit.Assert.assertEquals
import org.junit.Assert.assertTrue
import org.junit.Test

class PrintShiftTest {
    @Test fun centeredByDefault() {
        val w = ReceiptPrinter.textWeights(0)
        assertEquals(384, w.sum())
        assertEquals(w.first(), w.last())
    }

    @Test fun shiftMovesTheTextWithoutNarrowingIt() {
        val center = ReceiptPrinter.rowWeights(0)
        val left = ReceiptPrinter.rowWeights(-1 * ReceiptPrinter.DOTS_PER_MM)
        assertEquals(384, left.sum())
        assertEquals(center.first() - 8, left.first())
        assertEquals(center.last() + 8, left.last())
        assertEquals(center[1] + center[2], left[1] + left[2])
    }

    @Test fun everyShiftStaysOnThePaper() {
        for (mm in -ReceiptPrinter.MAX_SHIFT_MM..ReceiptPrinter.MAX_SHIFT_MM) {
            for (w in listOf(ReceiptPrinter.textWeights(mm * 8), ReceiptPrinter.rowWeights(mm * 8))) {
                assertEquals(384, w.sum())
                assertTrue(w.all { it >= 1 })
                assertEquals(w.toList(), ReceiptPrinter.columnDots(w).toList())
            }
        }
    }
}
