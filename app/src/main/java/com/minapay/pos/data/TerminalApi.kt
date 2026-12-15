package com.minapay.pos.data

import com.google.gson.Gson
import com.google.gson.JsonObject
import com.google.gson.JsonParser
import com.minapay.pos.BuildConfig
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import okhttp3.HttpUrl.Companion.toHttpUrl
import okhttp3.MediaType.Companion.toMediaType
import okhttp3.OkHttpClient
import okhttp3.Request
import okhttp3.RequestBody.Companion.toRequestBody
import java.io.IOException
import java.util.concurrent.TimeUnit

/** An error the server answered with ({error:{code, message}}), or a network failure (code "network"). */
class ApiException(val code: String, override val message: String, val httpStatus: Int = 0) : Exception(message) {
    /** The token is no longer valid: the terminal must be activated again. */
    val isUnauthenticated get() = httpStatus == 401
    /** The terminal or the merchant is stopped: payments are refused until the operator lifts it. */
    val isBlocked get() = code == "terminal_disabled" || code == "merchant_suspended"
}

/** Client for /terminal/v1. All calls run on the IO dispatcher and throw [ApiException]. */
class TerminalApi(private val tokenProvider: () -> String?, private val base: String = BuildConfig.API_BASE) {
    private val gson = Gson()
    private val json = "application/json; charset=utf-8".toMediaType()
    private val http = OkHttpClient.Builder()
        .connectTimeout(10, TimeUnit.SECONDS)
        .readTimeout(20, TimeUnit.SECONDS)
        .build()

    suspend fun activate(key: String, login: String, password: String, serial: String): ActivateResponse =
        call("POST", "activate", mapOf(
            "activation_key" to key, "login" to login, "password" to password,
            "serial" to serial, "app_version" to BuildConfig.VERSION_NAME,
        ), auth = false)

    suspend fun config(): TerminalConfig = call("GET", "config")

    suspend fun quote(amountJpy: Long): Quote = call("GET", "quote", query = mapOf("amount_jpy" to amountJpy.toString()))

    suspend fun createPayment(amountJpy: Long, currency: String, locale: String = "ja"): Payment =
        call("POST", "payments", mapOf("amount_jpy" to amountJpy, "currency" to currency, "locale" to locale))

    suspend fun payment(id: String): Payment = call("GET", "payments/$id")

    suspend fun cancel(id: String): Payment = call("POST", "payments/$id/cancel", emptyMap<String, Any>())

    suspend fun payments(limit: Int = 30, startingAfter: String? = null): PaymentList =
        call("GET", "payments", query = buildMap {
            put("limit", limit.toString())
            if (startingAfter != null) put("starting_after", startingAfter)
        })

    suspend fun heartbeat(status: Map<String, Any>): HeartbeatResponse =
        call("POST", "heartbeat", mapOf("app_version" to BuildConfig.VERSION_NAME, "status" to status))

    suspend fun appUpdate(): AppUpdateResponse = call("GET", "app-update")

    /** Streams the APK to [target], reporting the bytes written so far. */
    suspend fun download(path: String, target: java.io.File, progress: (Long) -> Unit) = withContext(Dispatchers.IO) {
        val req = Request.Builder().url(base + path).apply { tokenProvider()?.let { header("Authorization", "Bearer $it") } }.build()
        try {
            http.newBuilder().readTimeout(60, TimeUnit.SECONDS).build().newCall(req).execute().use { res ->
                if (!res.isSuccessful) throw parseError(res.code, res.body.string())
                res.body.byteStream().use { input ->
                    target.outputStream().use { out ->
                        val buf = ByteArray(64 * 1024)
                        var total = 0L
                        while (true) {
                            val n = input.read(buf)
                            if (n < 0) break
                            out.write(buf, 0, n)
                            total += n
                            progress(total)
                        }
                    }
                }
            }
        } catch (e: IOException) {
            throw ApiException("network", "更新ファイルをダウンロードできませんでした。通信状態を確認してください。")
        }
    }

    suspend fun logout() {
        call<JsonObject>("POST", "logout", emptyMap<String, Any>())
    }

    private suspend inline fun <reified T> call(
        method: String, path: String, body: Any? = null,
        query: Map<String, String> = emptyMap(), auth: Boolean = true,
    ): T = gson.fromJson(raw(method, path, body, query, auth), T::class.java)

    private suspend fun raw(method: String, path: String, body: Any?, query: Map<String, String>, auth: Boolean): String =
        withContext(Dispatchers.IO) {
            val url = (base + path).toHttpUrl().newBuilder().apply { query.forEach { (k, v) -> addQueryParameter(k, v) } }.build()
            val req = Request.Builder().url(url).header("Accept", "application/json").apply {
                if (auth) tokenProvider()?.let { header("Authorization", "Bearer $it") }
                if (method == "POST") post(gson.toJson(body ?: emptyMap<String, Any>()).toRequestBody(json)) else get()
            }.build()
            try {
                http.newCall(req).execute().use { res ->
                    val text = res.body.string()
                    if (res.isSuccessful) return@withContext text
                    throw parseError(res.code, text)
                }
            } catch (e: IOException) {
                throw ApiException("network", "サーバーに接続できません。通信状態を確認してください。")
            }
        }

    private fun parseError(status: Int, text: String): ApiException {
        val err = try { JsonParser.parseString(text).asJsonObject } catch (_: Exception) { null }
        err?.getAsJsonObject("error")?.let { e ->
            return ApiException(e.get("code")?.asString ?: "error", e.get("message")?.asString ?: "エラーが発生しました。", status)
        }
        // Laravel validation errors: {message, errors:{field:[...]}}
        val first = err?.getAsJsonObject("errors")?.entrySet()?.firstOrNull()?.value?.asJsonArray?.firstOrNull()?.asString
        return when {
            status == 401 -> ApiException("unauthenticated", "端末の認証が切れました。もう一度アクティベートしてください。", status)
            status == 429 -> ApiException("rate_limited", "アクセスが集中しています。少し待ってからもう一度お試しください。", status)
            first != null -> ApiException("invalid_request", first, status)
            else -> ApiException("server_error", "サーバーでエラーが発生しました（$status）。", status)
        }
    }
}
