package com.minapay.pos.data

import kotlinx.coroutines.runBlocking
import org.junit.Assert.assertEquals
import org.junit.Assert.assertNotNull
import org.junit.Assert.assertTrue
import org.junit.Assume.assumeTrue
import org.junit.Test

/**
 * Runs the client against a real platform server (local `php artisan serve`). Skipped unless
 * MINAPAY_E2E_BASE, MINAPAY_E2E_KEY, MINAPAY_E2E_LOGIN and MINAPAY_E2E_PASSWORD are set.
 */
class TerminalApiE2ETest {
    private val base = System.getenv("MINAPAY_E2E_BASE")

    private fun env(name: String): String = requireNotNull(System.getenv(name)) { "$name is not set" }

    @Test
    fun activateQuotePayCancelListLogout() = runBlocking {
        assumeTrue("set MINAPAY_E2E_BASE to run", base != null)
        var token: String? = null
        val api = TerminalApi({ token }, base!!)

        val bad = runCatching { api.activate("ACT-AAAA-BBBB", "M-0001", "wrong", "E2E-1") }.exceptionOrNull() as ApiException
        assertEquals("activation_failed", bad.code)

        val act = api.activate(env("MINAPAY_E2E_KEY"), env("MINAPAY_E2E_LOGIN"), env("MINAPAY_E2E_PASSWORD"), "E2E-1")
        token = act.token
        assertTrue(act.config.currencies.isNotEmpty())

        val q = api.quote(3240)
        assertEquals(3240L, q.amountJpy)

        val p = api.createPayment(3240, "XRP")
        assertEquals("awaiting_payment", p.status)
        assertNotNull(p.paymentUri)
        assertNotNull(p.payTo?.destinationTag)
        assertEquals(q.totalJpy, p.totalJpy)

        val again = api.payment(p.id)
        assertEquals(p.id, again.id)

        val canceled = api.cancel(p.id)
        assertEquals("canceled", canceled.status)
        val notCancelable = runCatching { api.cancel(p.id) }.exceptionOrNull() as ApiException
        assertEquals("invalid_state", notCancelable.code)

        val list = api.payments(10)
        assertEquals(p.id, list.data.first().id)

        api.appUpdate()   // shape only: latest may be null

        val hb = api.heartbeat(mapOf("zcs_sdk" to false))
        assertTrue(hb.ok)
        assertNotNull(hb.serverTime)

        api.logout()
        val after = runCatching { api.config() }.exceptionOrNull() as ApiException
        assertTrue(after.isUnauthenticated)
    }
}
