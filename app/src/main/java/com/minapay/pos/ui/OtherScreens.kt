package com.minapay.pos.ui

import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.clickable
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import com.minapay.pos.device.ZcsSdk
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.minapay.pos.BuildConfig
import com.minapay.pos.data.Payment
import com.minapay.pos.device.ReceiptPrinter
import com.minapay.pos.util.Format

@Composable
fun HistoryScreen(s: UiState, vm: AppViewModel) {
    var detail by remember { mutableStateOf<Payment?>(null) }
    Page(s.config?.merchant?.storeName ?: "", s.online, footer = {
        SecondaryButton("戻る", modifier = Modifier.weight(1f)) { vm.back() }
    }) {
        Text("取引履歴", fontWeight = FontWeight.Bold, fontSize = 18.sp)
        if (s.history.isEmpty() && !s.busy) Hint("この端末の取引はまだありません。")
        LazyColumn(Modifier.weight(1f)) {
            var lastDay = ""
            s.history.forEach { p ->
                val day = Format.day(p.created)
                if (day != lastDay) {
                    lastDay = day
                    item(key = "d$day") { Hint(day, Modifier.padding(top = 8.dp, bottom = 2.dp)) }
                }
                item(key = p.id) {
                    Row(
                        Modifier.fillMaxWidth().clickable { detail = p }.padding(vertical = 8.dp),
                        verticalAlignment = Alignment.CenterVertically,
                    ) {
                        p.currency?.let { CoinIcon(it, 28) }
                        Spacer(Modifier.width(8.dp))
                        Column(Modifier.weight(1f)) {
                            Text("${Format.crypto(p.cryptoAmount)} ${p.currency ?: ""}", fontWeight = FontWeight.Bold, fontSize = 14.sp)
                            Hint("${Format.time(p.created)} ／ ${Format.yen(p.totalJpy)}")
                            if (p.status == "detected") {
                                ConfirmProgress(p.confirmations?.current ?: 0, p.confirmations?.required ?: 1)
                            }
                        }
                        StatusBadge(p.status, Format.status(p.status))
                    }
                    HorizontalDivider(color = Line)
                }
            }
            if (s.historyMore) {
                item(key = "more") { SecondaryButton(if (s.busy) "読み込み中…" else "さらに表示", enabled = !s.busy) { vm.loadHistory() } }
            }
        }
    }
    detail?.let { p ->
        AlertDialog(
            onDismissRequest = { detail = null },
            title = { Text(Format.status(p.status)) },
            text = {
                Column(verticalArrangement = Arrangement.spacedBy(2.dp)) {
                    KeyValue("日時", Format.dateTime(p.created))
                    KeyValue("決済ID", p.id)
                    KeyValue("金額", Format.yen(p.totalJpy))
                    KeyValue("数量", "${Format.crypto(p.cryptoAmount)} ${p.currency ?: ""}")
                    KeyValue("レート", "1 ${p.currency ?: ""} ${Format.rate(p.rateJpy)}")
                    p.confirmations?.let { KeyValue("承認", "${it.current ?: 0} / ${it.required ?: 0}") }
                }
            },
            confirmButton = {
                if (p.isDone || p.isReceived) TextButton({ vm.print(p); detail = null }) { Text("印刷") }
            },
            dismissButton = { TextButton({ detail = null }) { Text("閉じる") } },
        )
    }
}

/** 用紙幅: 自動 follows the printer's answer; 80mm forces the 80 mm width for printers that do not report it. */
@Composable
private fun PaperWidth(on80: Boolean, vm: AppViewModel) {
    KeyValue("用紙幅", if (on80) "80mm" else "自動")
    Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
        SecondaryButton(if (on80) "自動" else "✓ 自動", modifier = Modifier.weight(1f)) { vm.setPaper80mm(false) }
        SecondaryButton(if (on80) "✓ 80mm" else "80mm", modifier = Modifier.weight(1f)) { vm.setPaper80mm(true) }
    }
    Hint("80mmの用紙で印刷が小さいときは「80mm」にして、テスト印刷で確かめてください。")
}

/** 印字位置: moves the receipt left or right in 1 mm steps; the buttons are never disabled (the view model keeps the range). */
@Composable
private fun PrintPosition(shift: Int, vm: AppViewModel) {
    KeyValue("印字位置", when {
        shift == 0 -> "中央"
        shift < 0 -> "左へ ${-shift}mm"
        else -> "右へ ${shift}mm"
    })
    Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
        SecondaryButton("← 左へ1mm", modifier = Modifier.weight(1f)) { vm.shiftPrint(-1) }
        SecondaryButton("右へ1mm →", modifier = Modifier.weight(1f)) { vm.shiftPrint(1) }
    }
    Hint("レシートが左右にずれるときは、ずれと反対の方向へ動かして、テスト印刷で確かめてください（最大${ReceiptPrinter.MAX_SHIFT_MM}mm）。")
}

@Composable
fun SettingsScreen(s: UiState, vm: AppViewModel) {
    var confirmLogout by remember { mutableStateOf(false) }
    val c = s.config
    Page(c?.merchant?.storeName ?: "", s.online, footer = {
        SecondaryButton("戻る", modifier = Modifier.weight(1f)) { vm.back() }
    }) {
        // The settings are longer than the screen: scroll, so every button stays reachable.
        Column(Modifier.weight(1f).fillMaxWidth().verticalScroll(rememberScrollState()), verticalArrangement = Arrangement.spacedBy(10.dp)) {
            Text("設定", fontWeight = FontWeight.Bold, fontSize = 18.sp)
            if (c != null) {
                KeyValue("店舗", c.merchant.storeName)
                KeyValue("加盟店コード", c.merchant.code)
                KeyValue("端末", c.terminal.deviceNo)
                KeyValue("決済モード", Format.mode(c.mode))
                KeyValue("受取ウォレット", "加盟店管理画面で設定済み（${c.currencies.size}通貨）")
            }
            KeyValue("アプリ版", "${BuildConfig.VERSION_NAME}（${BuildConfig.VERSION_CODE}）" + if (s.update == null) "　最新" else "")
            UpdateBanner(s) { vm.startUpdate() }
            KeyValue("通信", if (s.online) "オンライン" else "オフライン")
            Hint("設定の変更は加盟店管理画面で行います。")
            SecondaryButton("プリンターのテスト印刷") { vm.printTest() }
            PaperWidth(s.paper80mm, vm)
            PrintPosition(s.printShiftMm, vm)
            SecondaryButton("最新の設定を取得") { vm.refreshConfig() }
            SecondaryButton("端末の診断") { vm.diagnose() }
            SecondaryButton("印刷の詳細テスト") { vm.printProbe() }
        }
        SecondaryButton("ログアウト", enabled = !s.busy) { confirmLogout = true }
    }
    val askStorage = rememberLauncherForActivityResult(ActivityResultContracts.RequestMultiplePermissions()) {
        // Android gives the new group only to a new process: restart the app.
        val ctx = ZcsSdk.appContext ?: return@rememberLauncherForActivityResult
        if (ZcsSdk.storageGranted()) {
            ctx.packageManager.getLaunchIntentForPackage(ctx.packageName)?.let { i ->
                i.addFlags(android.content.Intent.FLAG_ACTIVITY_NEW_TASK or android.content.Intent.FLAG_ACTIVITY_CLEAR_TASK)
                ctx.startActivity(i)
                Runtime.getRuntime().exit(0)
            }
        }
    }
    s.diagnosis?.let { rows ->
        AlertDialog(
            onDismissRequest = { vm.closeDiagnosis() },
            title = { Text(s.diagnosisTitle) },
            text = {
                Column(Modifier.verticalScroll(rememberScrollState())) {
                    rows.forEach { (k, v) -> KeyValue(k, v) }
                    KeyValue("アプリ版", "${BuildConfig.VERSION_NAME}（${BuildConfig.VERSION_CODE}）")
                    Hint("うまく動かないときは、この画面の写真を運営に送ってください。")
                }
            },
            confirmButton = { TextButton({ vm.closeDiagnosis() }) { Text("閉じる") } },
            dismissButton = if (ZcsSdk.storageMayHelp()) {
                {
                    TextButton({
                        askStorage.launch(arrayOf(
                            android.Manifest.permission.READ_EXTERNAL_STORAGE,
                            android.Manifest.permission.WRITE_EXTERNAL_STORAGE,
                        ))
                    }) { Text("権限を許可して再起動") }
                }
            } else null,
        )
    }
    if (confirmLogout) {
        AlertDialog(
            onDismissRequest = { confirmLogout = false },
            title = { Text("ログアウトしますか？") },
            text = { Text("この端末の認証を解除します。再び使うには、加盟店管理画面で新しいアクティベートキーを発行してください。") },
            confirmButton = { TextButton({ confirmLogout = false; vm.logout() }) { Text("ログアウト", color = Danger) } },
            dismissButton = { TextButton({ confirmLogout = false }) { Text("やめる") } },
        )
    }
}
