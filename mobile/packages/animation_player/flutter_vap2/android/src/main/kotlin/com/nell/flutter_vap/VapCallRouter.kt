package com.nell.flutter_vap

import io.flutter.plugin.common.MethodCall
import io.flutter.plugin.common.MethodChannel
import java.util.HashMap

/** What the channel drives: the vap view, as far as the router needs it. */
internal interface VapPlayer {
    fun startFile(path: String)
    fun startAsset(asset: String)
    fun stop()
    fun setMute(muted: Boolean)
    fun setLoop(loop: Int)
}

/**
 * Answers the channel of one vap view.
 *
 * A play call (`playPath` / `playAsset`) is answered when the clip ends or fails, so its Result waits in [playResult]. Every other call
 * (`stop`, `setMute`, `setLoop`) is answered on the spot and never touches that waiting Result: `stop` used to take its place, so the reply
 * of the clip that was playing went to the stop call and the play future never completed (the gift queue waits on it).
 * Each Result is answered once ("Reply already submitted" takes the app down).
 */
internal class VapCallRouter(private val player: VapPlayer) {
    private var playResult: MethodChannel.Result? = null

    fun onMethodCall(call: MethodCall, result: MethodChannel.Result) {
        when (call.method) {
            "setMute" -> {
                player.setMute(call.argument<Boolean>("muted") ?: false)
                result.success(true)
            }
            "setLoop" -> {
                call.argument<Int>("loop")?.let { player.setLoop(it) }
                result.success(true)
            }
            "stop" -> {
                player.stop()
                result.success(true)
            }
            "playPath" -> {
                waitForPlay(result)
                call.argument<String>("path")?.let { player.startFile(it) }
            }
            "playAsset" -> {
                waitForPlay(result)
                call.argument<String>("asset")?.let { player.startAsset(it) }
            }
            else -> result.notImplemented()
        }
    }

    /** The view is gone: a play call still waiting is answered once, as a failure. */
    fun dispose() = answerPlay(failure("disposed"))

    /** A new play call replaces the one waiting: that one is answered (superseded), never left hanging or answered by the new clip's end. */
    private fun waitForPlay(result: MethodChannel.Result) {
        answerPlay(failure("superseded"))
        playResult = result
    }

    fun onComplete() = answerPlay(HashMap<String, String>().apply { put("status", "complete") })

    fun onFailed(errorMsg: String?) = answerPlay(failure(errorMsg ?: "unknown error"))

    private fun failure(errorMsg: String) = HashMap<String, String>().apply {
        put("status", "failure")
        put("errorMsg", errorMsg)
    }

    private fun answerPlay(payload: HashMap<String, String>) {
        val r = playResult
        playResult = null
        r?.success(payload)
    }
}
