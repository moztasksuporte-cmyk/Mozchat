plugins { id("com.android.application"); id("org.jetbrains.kotlin.android"); id("org.jetbrains.kotlin.plugin.compose"); id("com.google.devtools.ksp") }
// O Firebase só é activado se google-services.json existir (README 17.1)
if (file("google-services.json").exists()) apply(plugin = "com.google.gms.google-services")

android {
  namespace = "mz.mozchat"; compileSdk = 35
  defaultConfig { applicationId = "mz.mozchat"; minSdk = 26; targetSdk = 35; versionCode = 1; versionName = "0.1" }
  buildFeatures { compose = true }
  compileOptions { sourceCompatibility = JavaVersion.VERSION_17; targetCompatibility = JavaVersion.VERSION_17 }
  kotlinOptions { jvmTarget = "17" }
}
dependencies {
  implementation("com.google.android.gms:play-services-auth-api-phone:18.0.1")
  implementation("androidx.core:core-ktx:1.13.1")
  testImplementation("junit:junit:4.13.2")
  testImplementation("org.json:json:20240303")
  implementation(platform("com.google.firebase:firebase-bom:33.7.0"))
  implementation("com.google.firebase:firebase-messaging")
  implementation("androidx.room:room-runtime:2.6.1")
  implementation("androidx.room:room-ktx:2.6.1")
  ksp("androidx.room:room-compiler:2.6.1")
  implementation("io.getstream:stream-webrtc-android:1.1.3")
  implementation(platform("androidx.compose:compose-bom:2024.12.01"))
  implementation("androidx.compose.material3:material3")
  implementation("androidx.activity:activity-compose:1.9.3")
}
