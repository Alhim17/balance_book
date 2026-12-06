plugins {
    id("com.google.gms.google-services")
    alias(libs.plugins.android.application)
    alias(libs.plugins.kotlin.android)
}

android {
    namespace = "com.kelas.balancebook"
    compileSdk = 36  // ← gunakan 35, karena targetSdk max yang stabil saat ini

    defaultConfig {
        applicationId = "com.kelas.balancebook"
        minSdk = 26
        targetSdk = 36  // ← samakan dengan compileSdk
        versionCode = 1
        versionName = "1.0"

        testInstrumentationRunner = "androidx.test.runner.AndroidJUnitRunner"

        // URL backend default untuk build "release" (produksi), bisa di-override via -PBALANCEBOOK_API_BASE_URL=...
        val releaseApiBaseUrl = (project.findProperty("BALANCEBOOK_API_BASE_URL") as? String)
            ?.takeIf { it.isNotBlank() }
            ?: "https://balancebook.example.com/api/"
        buildConfigField("String", "API_BASE_URL", "\"$releaseApiBaseUrl\"")
    }

    buildTypes {
        debug {
            // +--------------------------------------------------------------+
            // |  Debug: arahkan ke Laravel di mesin dev via ADB reverse.     |
            // |                                                              |
            // |  Jalankan sekali di terminal (USB debugging aktif):          |
            // |      adb reverse tcp:8000 tcp:8000                           |
            // |                                                              |
            // |  Dengan ini HP fisik bisa mengakses localhost:8000 mesin     |
            // |  dev lewat kabel USB, tanpa bergantung ke WiFi/LAN.          |
            // +--------------------------------------------------------------+
            buildConfigField("String", "API_BASE_URL", "\"http://localhost:8000/api/\"")

            // Set true untuk memakai port adb reverse default (8000).
            buildConfigField("boolean", "API_USE_ADB_REVERSE", "true")
        }
        getByName("release") {  // ← fix syntax untuk .kts
            isMinifyEnabled = true
            isShrinkResources = true
            proguardFiles(
                getDefaultProguardFile("proguard-android-optimize.txt"),
                "proguard-rules.pro"
            )
            buildConfigField("boolean", "API_USE_ADB_REVERSE", "false")
        }
    }
    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_11
        targetCompatibility = JavaVersion.VERSION_11
    }
    kotlinOptions {
        jvmTarget = "11"
    }
    buildFeatures {
        viewBinding = true
        buildConfig = true
    }
}

dependencies {
    implementation(libs.androidx.core.ktx)
    implementation(libs.androidx.appcompat)
    // Kunci aplikasi: verifikasi wajah/sidik jari memakai BiometricPrompt sistem.
    implementation(libs.androidx.biometric)
    implementation(libs.material)
    implementation(libs.androidx.activity)
    implementation(libs.androidx.constraintlayout)
    implementation(libs.androidx.navigation.fragment.ktx)
    implementation(libs.androidx.navigation.ui.ktx)
    implementation(libs.androidx.recyclerview)
    implementation(libs.androidx.lifecycle.runtime.ktx)
    implementation(libs.retrofit)
    implementation(libs.converter.gson)
    implementation(libs.okhttp)
    implementation(libs.okhttp.logging)
    implementation(libs.google.auth)
    implementation(platform(libs.firebase.bom))
    implementation(libs.firebase.auth)
    testImplementation(libs.junit)
    androidTestImplementation(libs.androidx.junit)
    androidTestImplementation(libs.androidx.espresso.core)
}