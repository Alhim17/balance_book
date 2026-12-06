# Keep Retrofit / OkHttp / Gson models & interfaces
-keepattributes Signature, InnerClasses, EnclosingMethod
-keepattributes *Annotation*

-keep class com.kelas.balancebook.data.remote.** { *; }
-keep class com.kelas.balancebook.model.** { *; }

-keepclassmembers,allowshrinking,allowobfuscation class * {
    @com.google.gson.annotations.SerializedName <fields>;
}

# Retrofit service interfaces
-keep,allowobfuscation,allowshrinking interface com.kelas.balancebook.data.remote.BalanceBookApi { *; }

# Keep Biometric & Firebase classes referenced via reflection if any
-dontwarn okhttp3.**
-dontwarn retrofit2.**