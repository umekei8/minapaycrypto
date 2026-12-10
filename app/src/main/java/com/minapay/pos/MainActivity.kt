package com.minapay.pos

import android.os.Bundle
import android.view.WindowManager
import android.widget.Toast
import androidx.activity.ComponentActivity
import androidx.activity.compose.BackHandler
import androidx.activity.compose.setContent
import androidx.activity.viewModels
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.systemBarsPadding
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.collectAsState
import androidx.compose.runtime.getValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import com.minapay.pos.ui.ActivationKeyScreen
import com.minapay.pos.ui.AmountScreen
import com.minapay.pos.ui.AppViewModel
import com.minapay.pos.ui.BlockedScreen
import com.minapay.pos.ui.HistoryScreen
import com.minapay.pos.ui.LoginScreen
import com.minapay.pos.ui.MinaPayTheme
import com.minapay.pos.ui.QrScreen
import com.minapay.pos.ui.ReadyScreen
import com.minapay.pos.ui.ResultScreen
import com.minapay.pos.ui.Screen
import com.minapay.pos.ui.SettingsScreen

class MainActivity : ComponentActivity() {
    private val vm: AppViewModel by viewModels()

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        // A counter terminal: the screen stays on while the app is open.
        window.addFlags(WindowManager.LayoutParams.FLAG_KEEP_SCREEN_ON)
        setContent { MinaPayTheme { App(vm) } }
    }

    override fun onStart() {
        super.onStart()
        vm.onForeground()
    }

    override fun onStop() {
        super.onStop()
        vm.onBackground()
    }
}

@Composable
private fun App(vm: AppViewModel) {
    val s by vm.state.collectAsState()
    val context = LocalContext.current
    BackHandler(enabled = s.screen in setOf(Screen.History, Screen.Settings, Screen.ActivationKey)) { vm.back() }
    LaunchedEffect(s.notice) {
        s.notice?.let { Toast.makeText(context, it, Toast.LENGTH_SHORT).show(); vm.dismissMessages() }
    }
    Box(Modifier.fillMaxSize().systemBarsPadding()) {
        when (s.screen) {
            Screen.Login -> LoginScreen(s, vm)
            Screen.ActivationKey -> ActivationKeyScreen(s, vm)
            Screen.Ready -> ReadyScreen(s, vm)
            Screen.Amount -> AmountScreen(s, vm)
            Screen.Qr -> QrScreen(s, vm)
            Screen.Result -> ResultScreen(s, vm)
            Screen.History -> HistoryScreen(s, vm)
            Screen.Settings -> SettingsScreen(s, vm)
            Screen.Blocked -> BlockedScreen(s, vm)
        }
    }
    // Errors from actions; the blocked screen shows its own message.
    val error = s.error
    if (error != null && s.screen != Screen.Blocked) {
        AlertDialog(
            onDismissRequest = { vm.dismissMessages() },
            text = { Text(error) },
            confirmButton = { TextButton({ vm.dismissMessages() }) { Text("OK") } },
        )
    }
}
