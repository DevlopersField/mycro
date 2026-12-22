plugins {
    id("com.android.application")
    id("org.jetbrains.kotlin.android")
}
android {
    namespace = "com.mycrm.callapp"
    compileSdk = 34
    val appVer = (project.findProperty("appVer") as String?) ?: "1.0.0"
    val appCode = (project.findProperty("appCode") as String?)?.toIntOrNull() ?: 1
    defaultConfig {
        applicationId = "com.mycrm.callapp"
        minSdk = 26
        targetSdk = 34
        versionCode = appCode
        versionName = appVer
    }
    // Fixed signing key = new APK installs over the old one (updates keep working).
    // CI passes the key from the GitHub secret ANDROID_KEYSTORE_B64 (see README > Signing).
    // Without it the build still works but uses a throwaway debug key (updates then need an uninstall first).
    val ksFile = System.getenv("KS_FILE")
    if (ksFile != null && file(ksFile).exists()) {
        signingConfigs {
            getByName("debug") {
                storeFile = file(ksFile); storeType = "pkcs12"
                storePassword = System.getenv("KS_PASS") ?: "android"
                keyAlias = System.getenv("KS_ALIAS") ?: "androiddebugkey"
                keyPassword = System.getenv("KS_PASS") ?: "android"
            }
        }
    }
    buildTypes { release { isMinifyEnabled = false } }
    compileOptions { sourceCompatibility = JavaVersion.VERSION_17; targetCompatibility = JavaVersion.VERSION_17 }
    kotlinOptions { jvmTarget = "17" }
}
dependencies {
    implementation("androidx.core:core-ktx:1.12.0")
    implementation("androidx.work:work-runtime:2.9.0")
}
