package com.minapay.pos.ui

import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardCapitalization
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.minapay.pos.BuildConfig
import com.minapay.pos.R
import com.minapay.pos.util.Format

@Composable
fun LoginScreen(s: UiState, vm: AppViewModel) {
    var login by rememberSaveable { mutableStateOf(s.login) }
    var password by remember { mutableStateOf("") }
    Column(
        Modifier.fillMaxSize().background(Bg).padding(24.dp),
        verticalArrangement = Arrangement.spacedBy(12.dp, Alignment.CenterVertically),
        horizontalAlignment = Alignment.CenterHorizontally,
    ) {
        Image(painterResource(R.drawable.ic_minapay_logo), contentDescription = "みなペイ Crypto", modifier = Modifier.fillMaxWidth(0.8f))
        if (BuildConfig.FLAVOR == "staging") Text("ステージング（テストネット）", color = Warn, fontWeight = FontWeight.Bold)
        OutlinedTextField(login, { login = it }, label = { Text("加盟店コード（またはメールアドレス）") }, singleLine = true, modifier = Modifier.fillMaxWidth())
        OutlinedTextField(
            password, { password = it }, label = { Text("パスワード") }, singleLine = true,
            visualTransformation = PasswordVisualTransformation(),
            keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Password), modifier = Modifier.fillMaxWidth(),
        )
        Hint("加盟店管理画面と同じアカウントです。パスワードは端末に保存しません。")
        PrimaryButton("ログイン") { vm.submitLogin(login, password) }
    }
}

@Composable
fun ActivationKeyScreen(s: UiState, vm: AppViewModel) {
    var key by rememberSaveable { mutableStateOf("") }
    var scanning by remember { mutableStateOf(false) }
    Page("初期設定", footer = { SecondaryButton("戻る", modifier = Modifier.weight(1f)) { vm.backToLogin() } }) {
        Text("端末をアクティベート", fontWeight = FontWeight.Bold, fontSize = 18.sp)
        Hint("加盟店管理画面「端末管理」で発行したキーを入力してください（有効期限24時間・1回限り）。")
        OutlinedTextField(
            key, { key = it.uppercase() }, label = { Text("アクティベートキー") }, singleLine = true, placeholder = { Text("ACT-XXXX-XXXX") },
            keyboardOptions = KeyboardOptions(capitalization = KeyboardCapitalization.Characters), modifier = Modifier.fillMaxWidth(),
        )
        SecondaryButton("QRコードを読み取る") { scanning = true }
        Spacer(Modifier.weight(1f))
        PrimaryButton(if (s.busy) "アクティベート中…" else "アクティベート", enabled = !s.busy) { vm.activate(key) }
    }
    if (scanning) {
        QrScannerDialog(onResult = { key = it.trim().uppercase(); scanning = false }, onClose = { scanning = false })
    }
}

@Composable
fun ReadyScreen(s: UiState, vm: AppViewModel) {
    val c = s.config ?: return
    Page("初期設定") {
        Text("アクティベートしました", color = Ok, fontWeight = FontWeight.Bold, fontSize = 18.sp)
        KeyValue("店舗", c.merchant.storeName)
        KeyValue("端末", c.terminal.deviceNo)
        KeyValue("決済モード", Format.mode(c.mode))
        Row(verticalAlignment = Alignment.CenterVertically) {
            Text("通貨", color = Mid, fontSize = 14.sp, modifier = Modifier.padding(end = 70.dp))
            c.currencies.forEach { CoinIcon(it.code, 26); Spacer(Modifier.padding(2.dp)) }
        }
        if (c.currencies.isEmpty()) Text("受取ウォレットが登録された通貨がありません。加盟店管理画面で登録してください。", color = Danger, fontSize = 14.sp)
        Hint("受取ウォレットは加盟店管理画面で管理され、この端末では変更できません。")
        Spacer(Modifier.weight(1f))
        PrimaryButton("利用を開始") { vm.startUsing() }
    }
}

@Composable
fun BlockedScreen(s: UiState, vm: AppViewModel) {
    Page(s.config?.merchant?.storeName ?: "", s.online) {
        Text("現在この端末では決済できません", color = Danger, fontWeight = FontWeight.Bold, fontSize = 18.sp)
        Text(s.error ?: "", fontSize = 15.sp)
        Hint("運営または加盟店管理画面で状態を確認してください。")
        Spacer(Modifier.weight(1f))
        SecondaryButton("再確認") { vm.refreshConfig() }
        SecondaryButton("設定") { vm.openSettings() }
    }
}
