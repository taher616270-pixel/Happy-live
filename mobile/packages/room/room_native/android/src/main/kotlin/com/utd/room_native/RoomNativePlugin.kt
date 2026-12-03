package com.utd.room_native

import android.app.Activity
import android.app.PictureInPictureParams
import android.content.ComponentCallbacks
import android.content.Context
import android.content.Intent
import android.content.pm.PackageManager
import android.content.res.Configuration
import android.os.Build
import android.os.PowerManager
import android.util.Log
import android.util.Rational
import androidx.lifecycle.Lifecycle
import androidx.lifecycle.LifecycleEventObserver
import io.flutter.embedding.engine.plugins.FlutterPlugin
import io.flutter.embedding.engine.plugins.activity.ActivityAware
import io.flutter.embedding.engine.plugins.activity.ActivityPluginBinding
import io.flutter.embedding.engine.plugins.lifecycle.HiddenLifecycleReference
import io.flutter.plugin.common.MethodCall
import io.flutter.plugin.common.MethodChannel
import io.flutter.plugin.common.PluginRegistry

/**
 * The native half of the room: `room_service_channel` (keep-alive service and the
 * credentials the app-kill cleanup needs) and `pip_state_channel` (Dart marks a
 * screen floatable, native reports the window going in and out of picture in
 * picture). Registered by Flutter's plugin registrant, so an app without the room
 * feature carries none of it.
 */
class RoomNativePlugin : FlutterPlugin, ActivityAware, MethodChannel.MethodCallHandler {

    private var appContext: Context? = null
    private var roomChannel: MethodChannel? = null
    private var pipChannel: MethodChannel? = null

    private var activity: Activity? = null
    private var binding: ActivityPluginBinding? = null
    private var lifecycle: Lifecycle? = null

    // Whether leaving the app right now should shrink the room into a floating
    // window instead of just backgrounding it. Dart owns this: it is true only
    // while an audio room or a live broadcast is on screen, so pressing Home
    // anywhere else behaves normally.
    private var pipEligible = false
    private var inPip = false

    private val userLeaveHint = PluginRegistry.UserLeaveHintListener {
        // Pre-12 devices have no auto-enter, and Home does not go through onPause
        // early enough on all of them, so keep this hook too. The guards inside
        // make a second call a no-op.
        enterPipIfEligible("onUserLeaveHint")
    }

    private val lifecycleObserver = LifecycleEventObserver { _, event ->
        if (event == Lifecycle.Event.ON_PAUSE) enterPipIfEligible("onPause")
        reportPipState()
    }

    private val configCallbacks = object : ComponentCallbacks {
        override fun onConfigurationChanged(newConfig: Configuration) {
            reportPipState()
        }

        @Deprecated("Deprecated in Java")
        override fun onLowMemory() {
        }
    }

    override fun onAttachedToEngine(flutterPluginBinding: FlutterPlugin.FlutterPluginBinding) {
        appContext = flutterPluginBinding.applicationContext
        roomChannel = MethodChannel(flutterPluginBinding.binaryMessenger, ROOM_SERVICE_CHANNEL)
            .also { it.setMethodCallHandler(this) }
        pipChannel = MethodChannel(flutterPluginBinding.binaryMessenger, PIP_STATE_CHANNEL)
            .also { it.setMethodCallHandler(this) }
    }

    override fun onDetachedFromEngine(binding: FlutterPlugin.FlutterPluginBinding) {
        roomChannel?.setMethodCallHandler(null)
        pipChannel?.setMethodCallHandler(null)
        roomChannel = null
        pipChannel = null
        appContext = null
    }

    override fun onAttachedToActivity(binding: ActivityPluginBinding) {
        attach(binding)
    }

    override fun onReattachedToActivityForConfigChanges(binding: ActivityPluginBinding) {
        attach(binding)
    }

    override fun onDetachedFromActivityForConfigChanges() {
        detach()
    }

    override fun onDetachedFromActivity() {
        detach()
        // The activity is gone for good: the service has nothing left to keep alive.
        appContext?.let { it.stopService(Intent(it, RoomForegroundService::class.java)) }
    }

    private fun attach(binding: ActivityPluginBinding) {
        detach()
        this.binding = binding
        activity = binding.activity
        binding.addOnUserLeaveHintListener(userLeaveHint)
        lifecycle = (binding.lifecycle as HiddenLifecycleReference).lifecycle.also {
            it.addObserver(lifecycleObserver)
        }
        binding.activity.registerComponentCallbacks(configCallbacks)
        inPip = isInPip()
    }

    private fun detach() {
        binding?.removeOnUserLeaveHintListener(userLeaveHint)
        lifecycle?.removeObserver(lifecycleObserver)
        try {
            activity?.unregisterComponentCallbacks(configCallbacks)
        } catch (_: Exception) {
        }
        binding = null
        lifecycle = null
        activity = null
    }

    override fun onMethodCall(call: MethodCall, result: MethodChannel.Result) {
        when (call.method) {
            "startRoomService" -> startRoomService(call, result)
            "stopRoomService" -> {
                appContext?.let {
                    it.getSharedPreferences(PREFS, Context.MODE_PRIVATE).edit().clear().apply()
                    it.stopService(Intent(it, RoomForegroundService::class.java))
                }
                result.success("Room service stopped")
            }
            "setPipEligible" -> {
                pipEligible = call.argument<Boolean>("eligible") ?: false
                applyPipParams()
                result.success(null)
            }
            else -> result.notImplemented()
        }
    }

    private fun startRoomService(call: MethodCall, result: MethodChannel.Result) {
        val context = appContext
        if (context == null) {
            result.error("NO_CONTEXT", "Plugin is not attached", null)
            return
        }
        // Persist credentials so onTaskRemoved can POST quit_room after the Dart
        // isolate is gone. api_base_url is the runtime backend base (white-label)
        // used to build the URL.
        context.getSharedPreferences(PREFS, Context.MODE_PRIVATE)
            .edit()
            .putString("room_id", call.argument<String>("room_id") ?: "")
            .putString("room_token", call.argument<String>("token") ?: "")
            .putString("room_language_code", call.argument<String>("language_code") ?: "en")
            .putString("room_type", call.argument<String>("room_type") ?: "audio")
            .putString("api_base_url", call.argument<String>("api_base_url") ?: "")
            .apply()

        // Start the mediaPlayback foreground service to keep the process alive
        // (and audio playing) while backgrounded.
        context.startService(Intent(context, RoomForegroundService::class.java))
        result.success("Room service started")
    }

    private fun isInPip(): Boolean {
        val current = activity ?: return false
        return Build.VERSION.SDK_INT >= Build.VERSION_CODES.N && current.isInPictureInPictureMode
    }

    private fun reportPipState() {
        val now = isInPip()
        if (now == inPip) return
        inPip = now
        pipChannel?.invokeMethod(if (now) "enteredPiP" else "exitedPiP", null)
    }

    // Android decides when to shrink us, and it has two different answers.
    //
    // On 12+ setAutoEnterEnabled hands the whole decision to the system, so EVERY
    // way out of the app floats the room: Home, the Recents button, the swipe-up
    // gesture, tapping another app from the task switcher.
    //
    // Below 12 that flag does not exist and onUserLeaveHint is all there is - and
    // it fires for Home only. The Recents button never calls it, which is why
    // pressing Recents and opening another app left no floating window.
    private fun applyPipParams() {
        val current = activity ?: return
        if (Build.VERSION.SDK_INT < Build.VERSION_CODES.S) return
        if (!current.packageManager.hasSystemFeature(PackageManager.FEATURE_PICTURE_IN_PICTURE)) return
        try {
            current.setPictureInPictureParams(
                PictureInPictureParams.Builder()
                    .setAspectRatio(Rational(1, 1))
                    .setAutoEnterEnabled(pipEligible)
                    .build()
            )
        } catch (e: Exception) {
            Log.w(TAG, "PiP params refused: ${e.message}")
        }
    }

    // Auto-enter covers Home and the swipe gestures. It does NOT cover picking
    // another app out of Recents: the system reads that as a new task coming
    // forward, not as the user leaving us, so it never fires. onPause is the only
    // hook that still runs there.
    private fun enterPipIfEligible(reason: String) {
        val current = activity ?: return
        if (!pipEligible) return
        if (Build.VERSION.SDK_INT < Build.VERSION_CODES.O) return
        if (!current.packageManager.hasSystemFeature(PackageManager.FEATURE_PICTURE_IN_PICTURE)) return
        if (current.isInPictureInPictureMode || current.isFinishing) return

        // A dark screen is not someone stepping out to another app: without this
        // the room would be floating when the phone is picked back up.
        val power = current.getSystemService(Context.POWER_SERVICE) as? PowerManager
        if (power?.isInteractive == false) return

        try {
            current.enterPictureInPictureMode(
                PictureInPictureParams.Builder()
                    .setAspectRatio(Rational(1, 1))
                    .build()
            )
        } catch (e: Exception) {
            Log.w(TAG, "PiP refused ($reason): ${e.message}")
        }
    }

    companion object {
        private const val TAG = "RoomNativePlugin"
        const val ROOM_SERVICE_CHANNEL = "room_service_channel"
        const val PIP_STATE_CHANNEL = "pip_state_channel"
        const val PREFS = "room_prefs"
    }
}
