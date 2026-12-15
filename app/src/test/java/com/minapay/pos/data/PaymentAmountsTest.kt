package com.minapay.pos.data

import org.junit.Assert.assertEquals
import org.junit.Assert.assertNull
import org.junit.Test

class PaymentAmountsTest {
    private fun p(status: String, asked: String, got: String?) = Payment(
        id = "pay_x", status = status, amountJpy = 1000, totalJpy = 1000, currency = "BTC", cryptoAmount = asked, rateJpy = "15000000",
        network = "bitcoin", payTo = null, paymentUri = null, receivedAmount = got, confirmations = null, mode = "normal",
        platformFee = null, expiresAt = null, detectedAt = null, confirmedAt = null, created = null,
    )

    @Test fun shortfallAndExcess() {
        assertEquals("0.00001607", p("underpaid", "0.00021607", "0.00020000").shortfall)
        assertNull(p("underpaid", "0.00021607", "0.00020000").excess)
        assertEquals("0.00000393", p("overpaid", "0.00021607", "0.00022000").excess)
        assertNull(p("overpaid", "0.00021607", "0.00022000").shortfall)
        assertNull(p("confirmed", "0.00021607", "0.00021607").shortfall)
        assertNull(p("awaiting_payment", "0.00021607", null).shortfall)
    }
}
