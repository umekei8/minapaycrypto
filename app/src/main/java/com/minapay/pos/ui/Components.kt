package com.minapay.pos.ui

import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ColumnScope
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.RowScope
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.minapay.pos.R
import com.minapay.pos.device.coinIcon

@Composable
fun TopBar(title: String, online: Boolean = true) {
    Row(
        Modifier.fillMaxWidth().background(Primary).padding(horizontal = 12.dp, vertical = 8.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Image(painterResource(R.drawable.ic_minapay_logo), contentDescription = "みなペイ Crypto", modifier = Modifier.height(34.dp))
        Spacer(Modifier.weight(1f))
        if (!online) Text("オフライン", color = Color.White, fontSize = 12.sp, fontWeight = FontWeight.Bold, modifier = Modifier.padding(end = 8.dp))
        Text(title, color = Color.White, fontSize = 13.sp)
    }
}

@Composable
fun Page(title: String, online: Boolean = true, footer: (@Composable RowScope.() -> Unit)? = null, body: @Composable ColumnScope.() -> Unit) {
    Column(Modifier.fillMaxSize().background(Bg)) {
        TopBar(title, online)
        Column(Modifier.weight(1f).fillMaxWidth().padding(16.dp), verticalArrangement = Arrangement.spacedBy(10.dp), content = body)
        if (footer != null) {
            Row(Modifier.fillMaxWidth().padding(12.dp), horizontalArrangement = Arrangement.spacedBy(8.dp), content = footer)
        }
    }
}

@Composable
fun PrimaryButton(text: String, enabled: Boolean = true, modifier: Modifier = Modifier.fillMaxWidth(), onClick: () -> Unit) {
    Button(
        onClick = onClick, enabled = enabled, modifier = modifier.height(52.dp), shape = RoundedCornerShape(10.dp),
        colors = ButtonDefaults.buttonColors(containerColor = Primary),
    ) { Text(text, fontSize = 17.sp, fontWeight = FontWeight.Bold) }
}

@Composable
fun SecondaryButton(text: String, enabled: Boolean = true, modifier: Modifier = Modifier.fillMaxWidth(), onClick: () -> Unit) {
    OutlinedButton(onClick = onClick, enabled = enabled, modifier = modifier.height(48.dp), shape = RoundedCornerShape(10.dp)) {
        Text(text, fontSize = 15.sp, color = Ink)
    }
}

@Composable
fun Hint(text: String, modifier: Modifier = Modifier) = Text(text, color = Mid, fontSize = 13.sp, modifier = modifier)

@Composable
fun CoinIcon(code: String, size: Int = 28) {
    val id = coinIcon(code)
    if (id != null) {
        Image(painterResource(id), contentDescription = code, modifier = Modifier.size(size.dp))
    } else {
        Box(Modifier.size(size.dp))
    }
}

/** Coin icon + exact amount + code. */
@Composable
fun CryptoAmount(code: String, amount: String, fontSize: Int = 24) {
    Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.Center) {
        CoinIcon(code, (fontSize * 1.3).toInt())
        Spacer(Modifier.width(8.dp))
        Text(amount, fontSize = fontSize.sp, fontWeight = FontWeight.Bold, color = Ink)
        Spacer(Modifier.width(6.dp))
        Text(code, fontSize = (fontSize * 0.6).sp, color = Mid)
    }
}

@Composable
fun KeyValue(label: String, value: String) {
    Row(Modifier.fillMaxWidth().padding(vertical = 4.dp)) {
        Text(label, color = Mid, fontSize = 14.sp, modifier = Modifier.width(110.dp))
        Text(value, color = Ink, fontSize = 14.sp, modifier = Modifier.weight(1f))
    }
}

@Composable
fun StatusBadge(status: String, label: String) {
    val color = when (status) {
        "confirmed" -> Ok
        "detected" -> Info
        "underpaid", "overpaid" -> Warn
        "expired", "canceled", "failed" -> Light
        else -> Mid
    }
    Text(
        label, color = Color.White, fontSize = 12.sp, fontWeight = FontWeight.Bold,
        modifier = Modifier.background(color, RoundedCornerShape(6.dp)).padding(horizontal = 8.dp, vertical = 3.dp),
    )
}

/** Confirmation progress bar: current / required. */
@Composable
fun ConfirmProgress(current: Int, required: Int) {
    val req = required.coerceAtLeast(1)
    val frac = (current.coerceIn(0, req)).toFloat() / req
    Column(Modifier.fillMaxWidth()) {
        Box(Modifier.fillMaxWidth().height(8.dp).background(Line, RoundedCornerShape(4.dp))) {
            Box(Modifier.fillMaxWidth(frac).height(8.dp).background(Info, RoundedCornerShape(4.dp)))
        }
        Hint("承認 $current / $req", Modifier.padding(top = 4.dp))
    }
}

/** "新しいバージョンがあります" with the update button or the download progress. */
@Composable
fun UpdateBanner(s: UiState, onUpdate: () -> Unit) {
    val r = s.update ?: return
    Row(
        Modifier.fillMaxWidth().background(Info.copy(alpha = 0.08f), RoundedCornerShape(10.dp)).padding(horizontal = 12.dp, vertical = 8.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Column(Modifier.weight(1f)) {
            Text("新しいバージョン ${r.versionName} があります", fontSize = 14.sp, fontWeight = FontWeight.Bold, color = Ink)
            val p = s.updateProgress
            Hint(
                when {
                    p == null -> r.notes?.lineSequence()?.firstOrNull() ?: "決済の合間に更新してください（1分ほど）。"
                    p >= 1f -> "インストールしています…"
                    else -> "ダウンロード中 ${(p * 100).toInt()}%"
                },
            )
        }
        Spacer(Modifier.width(8.dp))
        OutlinedButton(onClick = onUpdate, enabled = s.updateProgress == null, shape = RoundedCornerShape(8.dp)) { Text("更新", color = Ink) }
    }
}
