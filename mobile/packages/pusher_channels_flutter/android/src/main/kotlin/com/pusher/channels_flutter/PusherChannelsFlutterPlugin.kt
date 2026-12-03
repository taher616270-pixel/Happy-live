package com.pusher.channels_flutter

import com.google.gson.Gson
import com.pusher.client.ChannelAuthorizer
import com.pusher.client.Pusher
import com.pusher.client.PusherOptions
import com.pusher.client.UserAuthenticator
import com.pusher.client.channel.*
import com.pusher.client.connection.ConnectionEventListener
import com.pusher.client.connection.ConnectionState
import com.pusher.client.connection.ConnectionStateChange
import com.pusher.client.util.HttpChannelAuthorizer
import io.flutter.Log
import android.app.Activity
import io.flutter.embedding.engine.plugins.FlutterPlugin
import io.flutter.embedding.engine.plugins.activity.ActivityAware
import io.flutter.embedding.engine.plugins.activity.ActivityPluginBinding
import io.flutter.plugin.common.MethodCall
import io.flutter.plugin.common.MethodChannel
import io.flutter.plugin.common.MethodChannel.MethodCallHandler
import io.flutter.plugin.common.MethodChannel.Result
import java.net.InetSocketAddress
import java.net.Proxy
import java.util.concurrent.Executors
import java.util.concurrent.Semaphore
import java.util.concurrent.TimeUnit
import android.os.Handler
import android.os.Looper
import com.pusher.client.AuthenticationFailureException
import com.pusher.client.AuthorizationFailureException

class PusherChannelsFlutterPlugin : FlutterPlugin, MethodCallHandler, ActivityAware,
    ConnectionEventListener, ChannelEventListener, SubscriptionEventListener,
    PrivateChannelEventListener, PrivateEncryptedChannelEventListener, PresenceChannelEventListener,
    ChannelAuthorizer, UserAuthenticator {
    private var activity: Activity? = null
    private lateinit var methodChannel: MethodChannel
    private var pusher: Pusher? = null
    private val TAG = "PusherChannelsFlutter"
    private val mainHandler = Handler(Looper.getMainLooper())

    // The library asks Dart for authorisation synchronously on the thread that made the call (`signin`) and
    // waits for the answer, and Dart answers on the main thread: a call that waits for auth must never run there.
    private val authExecutor = Executors.newSingleThreadExecutor { r ->
        Thread(r, "pusher-auth").apply { isDaemon = true }
    }

    private fun onMainThread() = Looper.myLooper() == Looper.getMainLooper()

    companion object {
        private const val AUTH_WAIT_SECONDS = 30L
    }

    override fun onAttachedToEngine(flutterPluginBinding: FlutterPlugin.FlutterPluginBinding) {
        methodChannel =
            MethodChannel(
                flutterPluginBinding.binaryMessenger,
                "pusher_channels_flutter"
            )
        methodChannel.setMethodCallHandler(this)
    }

    override fun onAttachedToActivity(binding: ActivityPluginBinding) {
        activity = binding.activity
    }

    override fun onReattachedToActivityForConfigChanges(binding: ActivityPluginBinding) {
        activity = binding.activity
    }

    override fun onDetachedFromActivityForConfigChanges() {
        activity = null
    }

    override fun onDetachedFromActivity() {
        activity = null
    }

    override fun onDetachedFromEngine(binding: FlutterPlugin.FlutterPluginBinding) {
        methodChannel.setMethodCallHandler(null)
    }

    override fun onMethodCall(call: MethodCall, result: Result) {
        when (call.method) {
            "init" -> this.init(call, result)
            "connect" -> this.connect(result)
            "disconnect" -> this.disconnect(result)
            "subscribe" -> this.subscribe(
                call.argument("channelName")!!,
                result
            )
            "unsubscribe" -> this.unsubscribe(
                call.argument("channelName")!!,
                result
            )
            "trigger" -> this.trigger(
                call.argument("channelName")!!,
                call.argument("eventName")!!,
                call.argument("data")!!,
                result
            )
            "getSocketId" -> this.getSocketId(result)
            "signin" -> this.signin(result)
            else -> {
                result.notImplemented()
            }
        }
    }

    private fun callback(method: String, args: Any) {
        activity?.runOnUiThread {
            methodChannel.invokeMethod(method, args)
        }
    }

    private fun init(
        call: MethodCall,
        result: Result
    ) {
        try {
            if (pusher != null) {
                pusher!!.disconnect()
            }
            val options = PusherOptions()
            if (call.argument<String>("cluster") != null) options.setCluster(call.argument("cluster"))
            if (call.argument<Boolean>("useTLS") != null) options.isUseTLS =
                call.argument("useTLS")!!
            if (call.argument<Long>("activityTimeout") != null) options.activityTimeout =
                call.argument("activityTimeout")!!
            if (call.argument<Long>("pongTimeout") != null) options.pongTimeout =
                call.argument("pongTimeout")!!
            if (call.argument<Int>("maxReconnectionAttempts") != null) options.maxReconnectionAttempts =
                call.argument("maxReconnectionAttempts")!!
            if (call.argument<Int>("maxReconnectGapInSeconds") != null) options.maxReconnectGapInSeconds =
                call.argument("maxReconnectGapInSeconds")!!
            if (call.argument<String>("authEndpoint") != null) options.channelAuthorizer =
                HttpChannelAuthorizer(call.argument("authEndpoint"))
            if (call.argument<String>("authorizer") != null) options.channelAuthorizer = this
            if (call.argument<Boolean>("userAuthenticator") == true) options.userAuthenticator = this
            if (call.argument<String>("proxy") != null) {
                val (host, port) = call.argument<String>("proxy")!!.split(':')
                options.proxy = Proxy(Proxy.Type.HTTP, InetSocketAddress(host, port.toInt()))
            }
            pusher = Pusher(call.argument("apiKey"), options)
            // Everything the server sends to the signed-in user, the watchlist's online/offline included
            // (`pusher_internal:watchlist_events`), goes to Dart as one callback.
            pusher!!.user().bindGlobal { event ->
                callback(
                    "onUserEvent", mapOf(
                        "eventName" to event.eventName,
                        "data" to event.data
                    )
                )
            }
            Log.i(TAG, "Start $pusher")
            result.success(null)
        } catch (e: Exception) {
            result.error(TAG, e.message, null)
        }
    }

    private fun connect(result: Result) {
        pusher!!.connect(this, ConnectionState.ALL)
        result.success(null)
    }

    private fun disconnect(result: Result) {
        pusher!!.disconnect()
        result.success(null)
    }

    private fun subscribe(channelName: String, result: Result) {
        val channel = when {
            channelName.startsWith("private-encrypted-") -> pusher!!.subscribePrivateEncrypted(
                channelName, this
            )
            channelName.startsWith("private-") -> pusher!!.subscribePrivate(channelName, this)
            channelName.startsWith("presence-") -> pusher!!.subscribePresence(
                channelName, this
            )
            else -> pusher!!.subscribe(channelName, this)
        }
        channel.bindGlobal(this)
        result.success(null)
    }

    private fun unsubscribe(channelName: String, result: Result) {
        pusher!!.unsubscribe(channelName)
        result.success(null)
    }

    // A channel whose subscription is not complete (or never made) is not there to send on: that is an answer
    // for Dart (`result.error`), never an exception out of onMethodCall.
    private fun trigger(channelName: String, eventName: String, data: String, result: Result) {
        try {
            when {
                channelName.startsWith("private-encrypted-") -> {
                    result.error(TAG, "It's not currently possible to send a message using private encrypted channels.", null)
                    return
                }
                channelName.startsWith("private-") -> {
                    val channel = pusher?.getPrivateChannel(channelName)
                    if (channel == null) {
                        result.error(TAG, "Channel $channelName is not subscribed", null)
                        return
                    }
                    channel.trigger(eventName, data)
                }
                channelName.startsWith("presence-") -> {
                    val channel = pusher?.getPresenceChannel(channelName)
                    if (channel == null) {
                        result.error(TAG, "Channel $channelName is not subscribed", null)
                        return
                    }
                    channel.trigger(eventName, data)
                }
                else -> {
                    result.error(TAG, "Messages can only be sent to private and presence channels.", null)
                    return
                }
            }
            result.success(null)
        } catch (e: Exception) {
            result.error(TAG, e.message ?: e.toString(), null)
        }
    }

    private fun signin(result: Result) {
        val current = pusher
        authExecutor.execute {
            try {
                current!!.signin()
                mainHandler.post { result.success(null) }
            } catch (e: Exception) {
                mainHandler.post { result.error(TAG, e.message, null) }
            }
        }
    }

    private fun getSocketId(result: Result) {
        val socketId = pusher!!.connection.socketId
        result.success(socketId)
    }

    // pusher-java-client 2.4.5 (checked in the jar): `InternalUser.getAuthenticationResponse` throws the UNCHECKED
    // `AuthenticationFailureException` when the answer lacks `auth` or `user_data` (or is null / not JSON), and the caller
    // (`ConnectionStateChangeHandler`, run by `WebSocketConnection.updateState` on the "pusher-java-client eventQueue" thread)
    // does not catch it: the thread dies and the app with it. So `authenticate` never throws and never returns anything but a
    // whole answer. The channel path is different: `ChannelManager.sendOrQueueSubscribeMessage` catches
    // `AuthorizationFailureException` and fails only that channel (`onSubscriptionError`), so `authorize` throws that one.
    private val unusableUserAuth = "{\"auth\":\"unavailable\",\"user_data\":\"{}\"}"

    private fun wholeUserAuth(o: Any?): String {
        return try {
            val json = if (o is String) o else Gson().toJson(o)
            val map = Gson().fromJson(json, Map::class.java)
            val auth = map?.get("auth")
            val data = map?.get("user_data")
            if (auth is String && auth.isNotEmpty() && data is String && data.isNotEmpty()) json else unusableUserAuth
        } catch (t: Throwable) {
            unusableUserAuth
        }
    }

    // Answers the library asks Dart for. `null` = no usable answer (the caller turns it into the library's own failure type).
    private fun askDart(method: String, args: Map<String, Any?>): String? {
        val answer = java.util.concurrent.atomic.AtomicReference<String?>(null)
        val answered = Semaphore(0)
        try {
            val act = activity
            if (act == null) {
                Log.e(TAG, "Pusher $method: no activity (background engine), no answer to give")
                return null
            }
            act.runOnUiThread {
                try {
                    methodChannel.invokeMethod(method, args, object : Result {
                        override fun success(o: Any?) {
                            try {
                                if (o != null) answer.set(Gson().toJson(o))
                            } catch (t: Throwable) {
                                Log.e(TAG, "Pusher $method: answer not readable: $t")
                            }
                            answered.release()
                        }
                        override fun error(s: String, s1: String?, o: Any?) {
                            Log.i(TAG, "Pusher $method error: $s")
                            answered.release()
                        }
                        override fun notImplemented() {
                            answered.release()
                        }
                    })
                } catch (t: Throwable) {
                    Log.e(TAG, "Pusher $method: could not ask Dart: $t")
                    answered.release()
                }
            }
        } catch (t: Throwable) {
            Log.i(TAG, "Pusher $method error: $t")
            return null
        }
        if (!answered.tryAcquire(AUTH_WAIT_SECONDS, TimeUnit.SECONDS)) {
            Log.e(TAG, "Pusher auth: no answer from Dart in ${AUTH_WAIT_SECONDS}s")
            return null
        }
        return answer.get()
    }

    override fun authorize(channelName: String?, socketId: String?): String? {
        if (onMainThread()) {
            Log.e(TAG, "Pusher authorize called on the main thread: refused (it would freeze the app)")
            throw AuthorizationFailureException("authorize must not run on the main thread")
        }
        return askDart("onAuthorizer", mapOf("channelName" to channelName, "socketId" to socketId))
            ?: throw AuthorizationFailureException("no authorization answer from the app")
    }

    // The server signs the user in for us: Dart asks the app's own endpoint (`POST /broadcasting/user-auth`)
    override fun authenticate(socketId: String?): String? {
        if (onMainThread()) {
            Log.e(TAG, "Pusher user authentication called on the main thread: refused (it would freeze the app)")
            throw AuthenticationFailureException("authenticate must not run on the main thread")
        }
        return try {
            val raw = askDart("onUserAuthentication", mapOf("socketId" to socketId))
            if (raw == null) unusableUserAuth else wholeUserAuth(raw)
        } catch (t: Throwable) {
            Log.e(TAG, "Pusher user authentication: $t")
            unusableUserAuth
        }
    }

    // Event handlers
    override fun onConnectionStateChange(change: ConnectionStateChange) {
        callback(
            "onConnectionStateChange", mapOf(
                "previousState" to change.previousState.toString(),
                "currentState" to change.currentState.toString()
            )
        )
    }

    override fun onSubscriptionSucceeded(channelName: String) {
        if (!channelName.startsWith("presence-")) {
            callback(
                "onEvent", mapOf(
                    "channelName" to channelName,
                    "eventName" to "pusher:subscription_succeeded",
                    "data" to emptyMap<String,String>()
                )
            )
        }
    }

    override fun onEvent(event: PusherEvent) {
        callback(
            "onEvent", mapOf(
                "channelName" to event.channelName,
                "eventName" to event.eventName,
                "userId" to event.userId,
                "data" to event.data
            )
        )
    }

    override fun onAuthenticationFailure(message: String, e: Exception) {
        callback(
            "onSubscriptionError", mapOf(
                "message" to message,
                "error" to e.toString()
            )
        )
    } 
    
    // Other ChannelEventListener methods
    override fun onUsersInformationReceived(channelName: String?, users: MutableSet<User>?) {
        val gson = Gson()
        val channel = pusher!!.getPresenceChannel(channelName)
        val hash = mutableMapOf<String, Any?>()
        // convert users back to original structure.
        for (user in users!!) {
            hash[user.id] = gson.fromJson(user.info, Map::class.java)
        }
        val data = mapOf(
            "presence" to mapOf(
                "count" to users.size,
                "ids" to users.map { it.id },
                "hash" to hash
            )
        )
        callback(
            "onEvent", mapOf(
                "channelName" to channelName,
                "eventName" to "pusher:subscription_succeeded",
                "userId" to channel.me.id,
                "data" to data
            )
        )
    }

    override fun onDecryptionFailure(event: String?, reason: String?) {
        callback(
            "onDecryptionFailure", mapOf(
                "event" to event,
                "reason" to reason
            )
        )
    }

    override fun userSubscribed(channelName: String, user: User) {
        callback(
            "onMemberAdded", mapOf(
                "channelName" to channelName,
                "user" to mapOf(
                    "userId" to user.id,
                    "userInfo" to user.info
                )
            )
        )
    }

    override fun userUnsubscribed(channelName: String, user: User) {
        callback(
            "onMemberRemoved", mapOf(
                "channelName" to channelName,
                "user" to mapOf(
                    "userId" to user.id,
                    "userInfo" to user.info
                )
            )
        )
    } // Other ChannelEventListener methods

    override fun onError(message: String, code: String?, e: Exception?) {
        callback(
            "onError", mapOf(
                "message" to message,
                "code" to code,
                "error" to e.toString()
            )
        )
    }

    override fun onError(message: String, e: Exception) {
        onError(message, "", e)
    }
}

