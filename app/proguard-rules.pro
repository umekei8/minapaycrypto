# ZCS SmartPos SDK: called through reflection (device/ZcsSdk.kt, ReceiptPrinter.kt, CustomerDisplay.kt).
-keep class com.zcs.** { *; }
-dontwarn com.zcs.**

# Gson reads and writes these by field name and generic type.
-keep class com.minapay.pos.data.** { *; }
-keepattributes Signature, *Annotation*, InnerClasses, EnclosingMethod
