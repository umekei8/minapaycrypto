package com.minapay.pos.ui

import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.aspectRatio
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableLongStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.FilterQuality
import androidx.compose.ui.graphics.asImageBitmap
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.minapay.pos.util.Format
import com.minapay.pos.util.Lang
import kotlinx.coroutines.delay
import java.time.Duration
import java.time.Instant

@Composable
fun AmountScreen(s: UiState, vm: AppViewModel) {
    val c = s.config ?: return
    val amount = s.amount.toLongOrNull() ?: 0L
    val q = s.quote?.takeIf { it.amountJpy == amount }
    val line = s.currency?.let { q?.currencies?.get(it) }
    Page(c.merchant.storeName, s.online, footer = {
        SecondaryButton("履歴", modifier = Modifier.weight(1f)) { vm.openHistory() }
        SecondaryButton("設定", modifier = Modifier.weight(1f)) { vm.openSettings() }
    }) {
        if (amount == 0L) UpdateBanner(s) { vm.startUpdate() }
        CustomerLangSwitch(s.customerLang) { vm.setCustomerLang(it) }
        Hint("お支払い金額（円）")
        Text(
            if (amount > 0) Format.yen(amount) else "¥0", fontSize = 40.sp, fontWeight = FontWeight.Bold,
            color = if (amount > 0) Ink else Line, textAlign = TextAlign.End, modifier = Modifier.fillMaxWidth(),
        )
        if (q != null && q.platformFee.payer == "customer" && q.platformFee.amountJpy > 0) {
            Text(
                "＋利用料（税込）${Format.yen(q.platformFee.amountJpy)} ＝ お支払い ${Format.yen(q.totalJpy)}",
                fontSize = 13.sp, color = Mid, textAlign = TextAlign.End, modifier = Modifier.fillMaxWidth(),
            )
        }
        Row(
            Modifier.fillMaxWidth().background(Color.White, RoundedCornerShape(10.dp)).border(1.dp, Line, RoundedCornerShape(10.dp)).padding(10.dp),
            verticalAlignment = Alignment.CenterVertically,
        ) {
            s.currency?.let { CoinIcon(it, 34) }
            Spacer(Modifier.width(10.dp))
            Column {
                Text(
                    ((if (amount > 0) line?.cryptoAmount?.let(Format::crypto) else null) ?: "—") + " " + (s.currency ?: ""),
                    fontSize = 20.sp, fontWeight = FontWeight.Bold,
                )
                Hint(if (line != null) "1 ${s.currency} ${Format.rate(line.rateJpy)}（目安）" else if (amount > 0 && q != null) "レートを取得できません" else "目安の数量を表示します")
            }
        }
        if (c.currencies.isEmpty()) {
            Text("利用できる通貨がありません。加盟店管理画面で受取ウォレットを登録してください。", color = Danger, fontSize = 14.sp)
        }
        Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(6.dp)) {
            c.currencies.forEach { cur ->
                val on = cur.code == s.currency
                Surface(
                    onClick = { vm.selectCurrency(cur.code) }, modifier = Modifier.weight(1f), shape = RoundedCornerShape(8.dp),
                    color = if (on) Primary.copy(alpha = 0.08f) else Color.White, border = BorderStroke(if (on) 2.dp else 1.dp, if (on) Primary else Line),
                ) {
                    Column(Modifier.padding(vertical = 6.dp), horizontalAlignment = Alignment.CenterHorizontally) {
                        CoinIcon(cur.code, 24)
                        Text(cur.code, fontSize = 11.sp, fontWeight = if (on) FontWeight.Bold else FontWeight.Normal)
                    }
                }
            }
        }
        Keypad(Modifier.weight(1f)) { vm.key(it) }
        PrimaryButton(if (s.busy) "作成中…" else "QRを表示", enabled = amount > 0 && s.currency != null && !s.busy && (line != null || q == null)) { vm.showQr() }
    }
}

@Composable
private fun Keypad(modifier: Modifier, onKey: (String) -> Unit) {
    val keys = listOf("1", "2", "3", "4", "5", "6", "7", "8", "9", "00", "0", "⌫")
    Column(modifier.fillMaxWidth(), verticalArrangement = Arrangement.spacedBy(6.dp)) {
        keys.chunked(3).forEach { row ->
            Row(Modifier.weight(1f).fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                row.forEach { k ->
                    Box(
                        Modifier.weight(1f).fillMaxWidth().height(56.dp).background(Color.White, RoundedCornerShape(8.dp))
                            .border(1.dp, Line, RoundedCornerShape(8.dp)).clickable { onKey(k) },
                        contentAlignment = Alignment.Center,
                    ) { Text(k, fontSize = 24.sp, fontWeight = FontWeight.Medium) }
                }
            }
        }
    }
}

@Composable
fun QrScreen(s: UiState, vm: AppViewModel) {
    val p = s.payment ?: return
    var confirmCancel by remember { mutableStateOf(false) }
    var now by remember { mutableLongStateOf(System.currentTimeMillis()) }
    LaunchedEffect(p.id) { while (true) { now = System.currentTimeMillis(); delay(1000) } }
    val expires = Format.instant(p.expiresAt)
    val left = expires?.let { Duration.between(Instant.ofEpochMilli(now).plus(vm.clockOffset), it).seconds.coerceAtLeast(0) }

    Page(s.config?.merchant?.storeName ?: "", s.online, footer = {
        SecondaryButton("戻る・取消", enabled = !s.busy, modifier = Modifier.weight(1f)) { confirmCancel = true }
    }) {
        Column(Modifier.fillMaxWidth(), horizontalAlignment = Alignment.CenterHorizontally, verticalArrangement = Arrangement.spacedBy(8.dp)) {
            CustomerLangSwitch(s.customerLang) { vm.setCustomerLang(it) }
            Hint("${Format.yen(p.totalJpy)} のお支払い")
            CryptoAmount(p.currency ?: "", Format.crypto(p.cryptoAmount), 26)
            val qr = s.qr
            if (qr != null) {
                Image(
                    qr.asImageBitmap(), contentDescription = "支払い用QRコード", filterQuality = FilterQuality.None,
                    modifier = Modifier.fillMaxWidth(0.8f).aspectRatio(1f),
                )
            } else {
                Text("QRコードを表示できません（テスト決済）", color = Danger)
            }
            Text(AppViewModel.qrHint(p), fontWeight = FontWeight.Bold, fontSize = 15.sp)
            Hint(
                (left?.let { "残り %d:%02d ／ ".format(it / 60, it % 60) } ?: "") + "送金を待っています…",
            )
        }
    }
    if (confirmCancel) {
        AlertDialog(
            onDismissRequest = { confirmCancel = false },
            title = { Text("この決済を取り消しますか？") },
            text = { Text("お客様がすでに送金した場合は取り消さず、受付画面を表示します。金額は残るので、通貨を変えてやり直せます。") },
            confirmButton = { TextButton({ confirmCancel = false; vm.cancelPayment() }) { Text("取り消す") } },
            dismissButton = { TextButton({ confirmCancel = false }) { Text("戻る") } },
        )
    }
}

@Composable
fun ResultScreen(s: UiState, vm: AppViewModel) {
    val p = s.payment ?: return
    Page(s.config?.merchant?.storeName ?: "", s.online) {
        Column(Modifier.fillMaxWidth().weight(1f), horizontalAlignment = Alignment.CenterHorizontally, verticalArrangement = Arrangement.spacedBy(10.dp, Alignment.CenterVertically)) {
            when {
                p.isDone -> {
                    Text("✓", fontSize = 64.sp, color = Ok)
                    Text("お支払い完了", fontSize = 24.sp, fontWeight = FontWeight.Bold)
                    CryptoAmount(p.currency ?: "", Format.crypto(p.cryptoAmount))
                    Hint(Format.yen(p.totalJpy))
                    if (p.status == "overpaid") Hint("指定より多く受け取りました（超過 ${Format.crypto(p.excess)} ${p.currency}）。差額の返金は加盟店管理画面の返金管理で記録できます。")
                }
                p.isReceived -> {
                    Text("◔", fontSize = 64.sp, color = Info)
                    Text("送金を受け付けました", fontSize = 22.sp, fontWeight = FontWeight.Bold)
                    CryptoAmount(p.currency ?: "", Format.crypto(p.cryptoAmount))
                    ConfirmProgress(p.confirmations?.current ?: 0, p.confirmations?.required ?: 1)
                    Hint("承認はサーバーが引き続き確認します。確定すると履歴とメールでお知らせします。", Modifier.padding(horizontal = 8.dp))
                }
                p.status == "underpaid" -> {
                    Text("!", fontSize = 64.sp, color = Warn)
                    Text("送金額が不足しています", fontSize = 22.sp, fontWeight = FontWeight.Bold)
                    KeyValue("請求", "${Format.crypto(p.cryptoAmount)} ${p.currency}")
                    KeyValue("受取", "${Format.crypto(p.receivedAmount)} ${p.currency}")
                    p.shortfall?.let { KeyValue("不足", "${Format.crypto(it)} ${p.currency}") }
                    Hint("お客様に不足分ちょうどを同じ送金先へ追加で送ってもらってください。期限まで自動で確認を続け、届けば完了になります。期限を過ぎた場合は、返金・追加請求を加盟店管理画面で対応してください。", Modifier.padding(horizontal = 8.dp))
                }
                else -> {
                    Text("×", fontSize = 64.sp, color = Light)
                    Text("この決済は${Format.status(p.status)}になりました", fontSize = 20.sp, fontWeight = FontWeight.Bold)
                    Hint("もう一度金額を入れてやり直してください。")
                }
            }
        }
        if (p.isDone || p.isReceived || p.status == "underpaid") {
            SecondaryButton(if (p.isDone) "レシートを印刷" else "受付控えを印刷") { vm.print(p) }
        }
        PrimaryButton("次の決済へ") { vm.nextPayment() }
    }
}

/** お客様表示 日本語 / English: switches the customer display and the receipt (remembered). */
@Composable
fun CustomerLangSwitch(lang: Lang, onChange: (Lang) -> Unit) {
    Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.End, verticalAlignment = Alignment.CenterVertically) {
        Hint("お客様表示 ")
        listOf(Lang.JA to "日本語", Lang.EN to "English").forEach { (l, label) ->
            val on = l == lang
            Surface(
                shape = RoundedCornerShape(8.dp),
                color = if (on) Ink else Color.White,
                border = BorderStroke(1.dp, if (on) Ink else Line),
                modifier = Modifier.padding(start = 6.dp).clickable { onChange(l) },
            ) {
                Text(label, color = if (on) Color.White else Ink, fontSize = 13.sp, fontWeight = FontWeight.Bold,
                    modifier = Modifier.padding(horizontal = 12.dp, vertical = 6.dp))
            }
        }
    }
}
