# libpag's native code looks Java classes up by name (JNI FindClass), e.g.
# org.libpag.TraceImage, which nothing in Java references - R8 removes them and the
# app dies in PAGLayer.<clinit> with ClassNotFoundException.
-keep class org.libpag.** { *; }
-keep class com.example.flutter_pag_plugin.** { *; }
