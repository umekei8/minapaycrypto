package com.minapay.pos.ui

import androidx.activity.ComponentActivity
import androidx.compose.runtime.collectAsState
import androidx.compose.runtime.getValue
import androidx.compose.ui.test.junit4.createAndroidComposeRule
import androidx.compose.ui.test.onNodeWithText
import androidx.compose.ui.test.performClick
import androidx.compose.ui.test.performScrollTo
import androidx.test.core.app.ApplicationProvider
import org.junit.Rule
import org.junit.Test
import org.junit.runner.RunWith
import org.robolectric.RobolectricTestRunner
import org.robolectric.annotation.Config
import org.robolectric.annotation.GraphicsMode

@RunWith(RobolectricTestRunner::class)
@GraphicsMode(GraphicsMode.Mode.NATIVE)
@Config(sdk = [35], qualifiers = "w360dp-h720dp-xhdpi")
class PrintShiftUiTest {
    @get:Rule val compose = createAndroidComposeRule<ComponentActivity>()

    @Test fun shiftButtonsWork() {
        val vm = AppViewModel(ApplicationProvider.getApplicationContext(), background = false)
        compose.setContent { MinaPayTheme { val s by vm.state.collectAsState(); SettingsScreen(s, vm) } }
        compose.onNodeWithText("← 左へ1mm").performClick()
        compose.waitForIdle()
        compose.onNodeWithText("左へ 1mm").assertExists()
        compose.onNodeWithText("右へ1mm →").performClick()
        compose.onNodeWithText("右へ1mm →").performClick()
        compose.waitForIdle()
        compose.onNodeWithText("右へ 1mm").assertExists()
        // The buttons stay pressable at the end of the range and after a test print.
        repeat(14) { compose.onNodeWithText("← 左へ1mm").performClick() }
        compose.onNodeWithText("左へ 12mm").assertExists()
        vm.printTest()
        compose.waitForIdle()
        compose.onNodeWithText("右へ1mm →").performScrollTo().performClick()
        compose.waitForIdle()
        compose.onNodeWithText("左へ 11mm").assertExists()
    }
}
