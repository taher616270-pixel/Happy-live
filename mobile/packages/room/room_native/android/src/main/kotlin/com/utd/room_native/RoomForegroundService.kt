package com.utd.room_native

import android.app.NotificationChannel
import android.app.NotificationManager
import android.app.PendingIntent
import android.app.Service
import android.content.Context
import android.content.Intent
import android.content.pm.ServiceInfo
import android.os.Build
import android.os.IBinder
import androidx.core.app.NotificationCompat
import java.net.HttpURLConnection
import java.net.URL

class RoomForegroundService : Service() {

    override fun onBind(intent: Intent): IBinder? = null

    override fun onStartCommand(intent: Intent?, flags: Int, startId: Int): Int {
        createNotificationChannel()

        val appIntent: Intent = packageManager.getLaunchIntentForPackage(packageName) ?: Intent()
        appIntent.action = Intent.ACTION_MAIN
        appIntent.addCategory(Intent.CATEGORY_LAUNCHER)

        val pendingIntent = PendingIntent.getActivity(
            this, 0, appIntent,
            PendingIntent.FLAG_IMMUTABLE or PendingIntent.FLAG_UPDATE_CURRENT
        )

        // The status-bar glyph is the app's own (generated per brand into the app
        // resources); a library cannot name another module's R, so look it up.
        val icon = resources.getIdentifier("ic_stat_notification", "drawable", packageName)
            .takeIf { it != 0 } ?: applicationInfo.icon

        val builder = NotificationCompat.Builder(applicationContext, CHANNEL_ID)
            .setSmallIcon(icon)
            .setContentTitle(intent?.getStringExtra("notification-title") ?: "Live Voice Room")
            .setContentText(intent?.getStringExtra("notification-des") ?: "Tap to return to the app")
            .setPriority(NotificationCompat.PRIORITY_MIN)
            .setCategory(NotificationCompat.CATEGORY_SERVICE)
            .setSilent(true)
            .setContentIntent(pendingIntent)
            .setOngoing(true)
            .setAutoCancel(true)

        // Android 14+ (targetSdk 34+) requires an explicit foregroundServiceType
        // on startForeground. MEDIA_PLAYBACK only - it needs no runtime permission
        // (unlike MICROPHONE, which would throw if RECORD_AUDIO is not granted,
        // e.g. for audience users). Guarded so a failure can never crash room entry.
        try {
            if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.Q) {
                startForeground(
                    ID,
                    builder.build(),
                    ServiceInfo.FOREGROUND_SERVICE_TYPE_MEDIA_PLAYBACK
                )
            } else {
                startForeground(ID, builder.build())
            }
        } catch (e: Exception) {
            // If the OS refuses the foreground promotion, fall back to running as a
            // plain started service so onTaskRemoved still fires for quit_room.
            try {
                startForeground(ID, builder.build())
            } catch (_: Exception) {
            }
        }
        return START_STICKY
    }

    /// App swiped from recents: fire the quit_room backend cleanup before the
    /// process dies (the Dart isolate is already gone). Mirrors the iOS
    /// applicationWillTerminate path.
    override fun onTaskRemoved(rootIntent: Intent?) {
        try {
            val prefs = getSharedPreferences(RoomNativePlugin.PREFS, Context.MODE_PRIVATE)
            val roomId = prefs.getString("room_id", null)
            val token = prefs.getString("room_token", null)
            val lang = prefs.getString("room_language_code", "en") ?: "en"
            val apiBaseUrl = prefs.getString("api_base_url", null)
            // No hardcoded host: the URL is built from the runtime base persisted
            // by Dart. Without it there is nothing to call (white-label).
            if (!roomId.isNullOrEmpty() && !token.isNullOrEmpty() &&
                !apiBaseUrl.isNullOrEmpty()) {
                sendQuitRoom(apiBaseUrl, roomId, token, lang)
                prefs.edit().clear().apply()
            }
        } catch (_: Exception) {
        }
        stopSelf()
        super.onTaskRemoved(rootIntent)
    }

    private fun sendQuitRoom(apiBaseUrl: String, roomId: String, token: String, lang: String) {
        val thread = Thread {
            var conn: HttpURLConnection? = null
            try {
                // apiBaseUrl is the runtime backend base (e.g. https://host/api),
                // persisted by Dart from EndPoints.baseURL. No client literal.
                val base = apiBaseUrl.trimEnd('/')
                val url = URL("$base/rooms/quit_room")
                conn = (url.openConnection() as HttpURLConnection).apply {
                    requestMethod = "POST"
                    connectTimeout = 5000
                    readTimeout = 5000
                    doOutput = true
                    setRequestProperty("Accept", "application/json")
                    setRequestProperty("Content-Type", "application/json; charset=utf-8")
                    setRequestProperty("Authorization", "Bearer $token")
                    setRequestProperty("X-localization", if (lang == "ar") "ar" else "en")
                }
                conn.outputStream.use { it.write("{\"room_id\":\"$roomId\"}".toByteArray(Charsets.UTF_8)) }
                conn.responseCode // force the request to be sent
            } catch (_: Exception) {
            } finally {
                conn?.disconnect()
            }
        }
        thread.start()
        // Give the request a short window to complete before the process is killed.
        thread.join(4500)
    }

    override fun onDestroy() {
        stopForeground(true)
        stopSelf()
        super.onDestroy()
    }

    private fun createNotificationChannel() {
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O) {
            val channel = NotificationChannel(CHANNEL_ID, CHANNEL_NAME, NotificationManager.IMPORTANCE_MIN)
            channel.description = CHANNEL_DESC
            channel.setSound(null, null)
            channel.enableVibration(false)
            getSystemService(NotificationManager::class.java).createNotificationChannel(channel)
        }
    }

    companion object {
        private const val ID = 65532
        private const val CHANNEL_ID = "channel"
        private const val CHANNEL_NAME = "channel name"
        private const val CHANNEL_DESC = "channel desc"
    }
}
