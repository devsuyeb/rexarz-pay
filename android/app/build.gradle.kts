import java.util.Properties

plugins {
    id("com.android.application")
    id("org.jetbrains.kotlin.android")
}

val keystoreProps = Properties()
val keystoreFile = rootProject.file("keystore.properties")
if (keystoreFile.exists()) {
    keystoreFile.inputStream().use { keystoreProps.load(it) }
}

val envKeystorePath: String? = System.getenv("REXARZ_KEYSTORE_PATH")?.takeIf { it.isNotBlank() }
val hasEnvSigning = envKeystorePath != null &&
    !System.getenv("REXARZ_STORE_PASSWORD").isNullOrBlank() &&
    !System.getenv("REXARZ_KEY_ALIAS").isNullOrBlank() &&
    !System.getenv("REXARZ_KEY_PASSWORD").isNullOrBlank()

android {
    namespace = "com.mfs.gateway"
    compileSdk = 34

    defaultConfig {
        applicationId = "com.rexarz.pay"
        minSdk = 24
        targetSdk = 34
        versionCode = 4
        versionName = "1.2.0"
    }

    signingConfigs {
        if (hasEnvSigning || keystoreFile.exists()) {
            create("release") {
                storeFile = file(envKeystorePath ?: keystoreProps.getProperty("storeFile"))
                storePassword = System.getenv("REXARZ_STORE_PASSWORD") ?: keystoreProps.getProperty("storePassword")
                keyAlias = System.getenv("REXARZ_KEY_ALIAS") ?: keystoreProps.getProperty("keyAlias")
                keyPassword = System.getenv("REXARZ_KEY_PASSWORD") ?: keystoreProps.getProperty("keyPassword")
            }
        }
    }

    buildTypes {
        release {
            isMinifyEnabled = false
            signingConfig = if (hasEnvSigning || keystoreFile.exists()) {
                signingConfigs.getByName("release")
            } else {
                signingConfigs.getByName("debug")
            }
            proguardFiles(
                getDefaultProguardFile("proguard-android-optimize.txt"),
                "proguard-rules.pro"
            )
        }
    }

    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_17
        targetCompatibility = JavaVersion.VERSION_17
    }
    kotlinOptions {
        jvmTarget = "17"
    }
}

dependencies {
    implementation("androidx.core:core-ktx:1.12.0")
    implementation("androidx.appcompat:appcompat:1.6.1")
    implementation("com.google.android.material:material:1.11.0")
}
