plugins {
    id("com.android.application")
}

android {
    namespace = "com.petproducts.prices"
    compileSdk = 35

    defaultConfig {
        applicationId = "com.petproducts.prices"
        minSdk = 26
        targetSdk = 35
        versionCode = 7
        versionName = "1.5.0"
    }

    // חתימה במפתח הקבוע של TBM (מ-GitHub Secrets, לא בקוד)
    val ksPass: String? = System.getenv("TBM_KS_PASS")?.trim()?.ifEmpty { null }
    signingConfigs {
        if (ksPass != null && file("tbm-release.jks").exists()) {
            create("tbm") {
                storeFile = file("tbm-release.jks")
                storePassword = ksPass
                keyAlias = "tbm"
                keyPassword = ksPass
            }
        }
    }
    buildTypes {
        release {
            isMinifyEnabled = false
            signingConfig = signingConfigs.findByName("tbm") ?: signingConfigs.getByName("debug")
        }
    }
    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_17
        targetCompatibility = JavaVersion.VERSION_17
    }
    lint {
        abortOnError = false
        checkReleaseBuilds = false
    }
}

dependencies {
    implementation("com.google.android.gms:play-services-code-scanner:16.1.0")
}
