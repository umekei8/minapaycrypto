plugins {
    id("com.android.application")
    id("org.jetbrains.kotlin.plugin.compose")
}

// Release signing comes from the environment (GitHub Actions secrets). Without it the
// release build stays unsigned and only the debug build is installable.
val releaseKeystore: String? = System.getenv("ANDROID_KEYSTORE_FILE")

android {
    namespace = "com.minapay.pos"
    compileSdk = 37

    defaultConfig {
        applicationId = "com.minapay.pos"
        minSdk = 29
        targetSdk = 37
        // CI passes the run number so every build installs over the previous one.
        versionCode = (System.getenv("VERSION_CODE") ?: "200").toInt()
        versionName = "2.0.0"
        // The ZCS SDK ships ARM libraries only, so the terminal is ARM: x86 copies are dead weight.
        ndk { abiFilters += listOf("arm64-v8a", "armeabi-v7a") }
    }

    signingConfigs {
        if (releaseKeystore != null) {
            create("release") {
                storeFile = file(releaseKeystore)
                storePassword = System.getenv("ANDROID_KEYSTORE_PASSWORD")
                keyAlias = System.getenv("ANDROID_KEY_ALIAS")
                keyPassword = System.getenv("ANDROID_KEY_PASSWORD")
            }
        }
    }

    flavorDimensions += "server"
    productFlavors {
        // Staging uses testnets; it installs next to the production app.
        create("staging") {
            dimension = "server"
            applicationIdSuffix = ".staging"
            versionNameSuffix = "-staging"
            buildConfigField("String", "API_BASE", "\"https://staging.minapay-crypto.com/api/terminal/v1/\"")
            resValue("string", "app_name", "みなペイ(STG)")
        }
        create("production") {
            dimension = "server"
            buildConfigField("String", "API_BASE", "\"https://api.minapay-crypto.com/terminal/v1/\"")
            resValue("string", "app_name", "みなペイ Crypto")
        }
    }

    buildTypes {
        release {
            // Shrinks the APK (download size for self-updates). Keep rules: proguard-rules.pro.
            isMinifyEnabled = true
            proguardFiles(getDefaultProguardFile("proguard-android-optimize.txt"), "proguard-rules.pro")
            if (releaseKeystore != null) signingConfig = signingConfigs.getByName("release")
        }
    }

    buildFeatures {
        compose = true
        buildConfig = true
        resValues = true
    }

    // JVM unit tests: android.* stubs return defaults instead of throwing (OkHttp logs through Log);
    // resources are included so Robolectric can render the screens (ScreenshotTest).
    testOptions.unitTests.isReturnDefaultValues = true
    testOptions.unitTests.isIncludeAndroidResources = true

    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_17
        targetCompatibility = JavaVersion.VERSION_17
    }
}

kotlin {
    compilerOptions {
        jvmTarget.set(org.jetbrains.kotlin.gradle.dsl.JvmTarget.JVM_17)
    }
}

dependencies {
    // ZCS SmartPos SDK (printer, customer display, serial number), used through reflection.
    // core-3.2.1.jar is left out: it bundles an old zxing that clashes with zxing:core below.
    implementation(fileTree(mapOf("dir" to "libs", "include" to listOf("*.aar"))))

    val composeBom = platform("androidx.compose:compose-bom:2026.04.01")
    implementation(composeBom)
    implementation("androidx.compose.ui:ui")
    implementation("androidx.compose.material3:material3")
    implementation("androidx.activity:activity-compose:1.13.0")
    implementation("androidx.lifecycle:lifecycle-viewmodel-compose:2.11.0")
    implementation("androidx.lifecycle:lifecycle-runtime-ktx:2.11.0")

    implementation("com.squareup.okhttp3:okhttp:5.4.0")
    implementation("com.google.code.gson:gson:2.14.0")
    implementation("org.jetbrains.kotlinx:kotlinx-coroutines-android:1.11.0")

    // QR: generation (zxing) and reading the activation key with the camera (ML Kit, bundled model).
    implementation("com.google.zxing:core:3.5.4")
    implementation("androidx.camera:camera-camera2:1.4.2")
    implementation("androidx.camera:camera-lifecycle:1.4.2")
    implementation("androidx.camera:camera-view:1.4.2")
    implementation("com.google.mlkit:barcode-scanning:17.3.0")

    testImplementation("junit:junit:4.13.2")
    testImplementation("org.robolectric:robolectric:4.16")
    testImplementation(composeBom)
    testImplementation("androidx.compose.ui:ui-test-junit4")
    debugImplementation("androidx.compose.ui:ui-test-manifest")
}
