package com.minapay.pos.ui

import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.lightColorScheme
import androidx.compose.runtime.Composable
import androidx.compose.ui.graphics.Color

val Primary = Color(0xFFE31E52)
val Ink = Color(0xFF1E2027)
val Mid = Color(0xFF5A5D6C)
val Light = Color(0xFF9B9EAC)
val Line = Color(0xFFDCDEE4)
val Bg = Color(0xFFF9F9FB)
val Ok = Color(0xFF16A34A)
val Info = Color(0xFF2563EB)
val Danger = Color(0xFFDC2626)
val Warn = Color(0xFFF98C04)

@Composable
fun MinaPayTheme(content: @Composable () -> Unit) {
    MaterialTheme(
        colorScheme = lightColorScheme(
            primary = Primary, onPrimary = Color.White, background = Bg, surface = Color.White,
            onBackground = Ink, onSurface = Ink, error = Danger,
        ),
        content = content,
    )
}
