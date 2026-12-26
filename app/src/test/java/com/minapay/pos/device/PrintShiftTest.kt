package com.minapay.pos.device

import org.junit.Assert.assertArrayEquals
import org.junit.Assert.assertEquals
import org.junit.Assert.assertTrue
import org.junit.Test

class PrintShiftTest {
    @Test fun middleSendsTheUsualWeights() {
        assertArrayEquals(intArrayOf(2, 44, 2), ReceiptPrinter.textWeights(0))
        assertArrayEquals(intArrayOf(2, 19, 25, 2), ReceiptPrinter.rowWeights(0))
    }

    @Test fun oneMmLeftMovesEveryColumn8Dots() {
        val center = ReceiptPrinter.columnDots(ReceiptPrinter.rowWeights(0))
        val left = ReceiptPrinter.columnDots(ReceiptPrinter.rowWeights(-1))
        assertEquals(center[0] - 8, left[0])
        assertEquals(center[3] + 8, left[3])
    }

    @Test fun wideLineIs72mmWith2mmMargins() {
        val w = ReceiptPrinter.textWeights(0, wide = true)
        assertArrayEquals(intArrayOf(4, 136, 4), w)
        val left = ReceiptPrinter.textWeights(-1, wide = true)
        assertArrayEquals(intArrayOf(2, 136, 6), left)
    }

    @Test fun everyShiftStaysOnThePaper() {
        for (mm in -ReceiptPrinter.MAX_SHIFT_MM..ReceiptPrinter.MAX_SHIFT_MM) {
            for (w in listOf(ReceiptPrinter.textWeights(mm), ReceiptPrinter.rowWeights(mm), ReceiptPrinter.textWeights(mm, true), ReceiptPrinter.rowWeights(mm, true))) {
                assertTrue(w.all { it >= 1 })
                assertTrue(ReceiptPrinter.columnDots(w).sum() <= 384)
            }
        }
    }
}
