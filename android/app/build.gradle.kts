import java.util.Properties

plugins {
    id("com.android.application")
    id("org.jetbrains.kotlin.android")
}

// Podpisový kľúč: z keystore.properties (lokálne) alebo z premenných prostredia (GitHub Actions)
val ksProps = Properties().apply {
    val f = rootProject.file("keystore.properties")
    if (f.exists()) f.inputStream().use { load(it) }
}
fun ks(key: String, env: String): String? = ksProps.getProperty(key) ?: System.getenv(env)

val vCode = (System.getenv("APP_VERSION_CODE") ?: "1").toInt()
val vName = System.getenv("APP_VERSION_NAME") ?: "3.0.$vCode"

android {
    namespace = "sk.firesport.app"
    compileSdk = 35

    defaultConfig {
        applicationId = "sk.firesport.app"
        minSdk = 26
        targetSdk = 35
        versionCode = vCode
        versionName = vName
        buildConfigField("String", "DEFAULT_URL", "\"https://rgogola-wms.eu/firesportv3/\"")
        buildConfigField("String", "GITHUB_REPO", "\"richardgogola12/firesport_v3\"")
    }

    signingConfigs {
        create("release") {
            val path = ks("storeFile", "KEYSTORE_FILE")
            if (path != null) {
                storeFile = file(path)
                storePassword = ks("storePassword", "KEYSTORE_PASSWORD")
                keyAlias = ks("keyAlias", "KEY_ALIAS")
                keyPassword = ks("keyPassword", "KEY_PASSWORD")
            }
        }
    }

    buildTypes {
        release {
            isMinifyEnabled = false
            val rel = signingConfigs.getByName("release")
            signingConfig = if (rel.storeFile != null) rel else signingConfigs.getByName("debug")
        }
    }
    buildFeatures { buildConfig = true }
    lint { checkReleaseBuilds = false }
    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_17
        targetCompatibility = JavaVersion.VERSION_17
    }
    kotlinOptions { jvmTarget = "17" }
}

dependencies {
    implementation("androidx.appcompat:appcompat:1.7.0")
    implementation("androidx.biometric:biometric:1.1.0")
    implementation("androidx.webkit:webkit:1.12.1")
    implementation("androidx.swiperefreshlayout:swiperefreshlayout:1.1.0")
    implementation("com.google.android.material:material:1.12.0")
    implementation("androidx.core:core-splashscreen:1.0.1")
}
