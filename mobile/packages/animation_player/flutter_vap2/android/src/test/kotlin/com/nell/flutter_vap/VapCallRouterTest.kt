package com.nell.flutter_vap

import io.flutter.plugin.common.MethodCall
import io.flutter.plugin.common.MethodChannel
import org.junit.Assert.assertEquals
import org.junit.Assert.assertTrue
import org.junit.Test

/** One reply per call, and a `stop` never takes the place of the reply a playing clip still owes. */
class VapCallRouterTest {
    private class Recorder : MethodChannel.Result {
        val replies = mutableListOf<Any?>()
        override fun success(value: Any?) {
            replies.add(value)
        }

        override fun error(code: String, message: String?, details: Any?) {
            replies.add("error:$code")
        }

        override fun notImplemented() {
            replies.add("notImplemented")
        }
    }

    private class FakePlayer : VapPlayer {
        val calls = mutableListOf<String>()
        override fun startFile(path: String) {
            calls.add("startFile:$path")
        }

        override fun startAsset(asset: String) {
            calls.add("startAsset:$asset")
        }

        override fun stop() {
            calls.add("stop")
        }

        override fun setMute(muted: Boolean) {
            calls.add("setMute:$muted")
        }

        override fun setLoop(loop: Int) {
            calls.add("setLoop:$loop")
        }
    }

    private val player = FakePlayer()
    private val router = VapCallRouter(player)

    private fun call(method: String, vararg args: Pair<String, Any>): Recorder {
        val r = Recorder()
        router.onMethodCall(MethodCall(method, args.toMap()), r)
        return r
    }

    @Test
    fun stopAfterPlayPathLeavesTheClipsReplyForTheClip() {
        val play = call("playPath", "path" to "/a.mp4")
        val stop = call("stop")
        assertEquals("stop is answered on the spot", listOf<Any?>(true), stop.replies)
        assertEquals("stop reaches the player", listOf("startFile:/a.mp4", "stop"), player.calls)
        assertTrue("the play call is still waiting", play.replies.isEmpty())

        router.onComplete()

        assertEquals(listOf<Any?>(mapOf("status" to "complete")), play.replies)
        assertEquals("the stop call is never answered a second time", listOf<Any?>(true), stop.replies)
    }

    @Test
    fun aFailureAfterAStopStillReachesThePlayCall() {
        val play = call("playPath", "path" to "/a.mp4")
        call("stop")
        router.onFailed("boom")
        assertEquals(listOf<Any?>(mapOf("status" to "failure", "errorMsg" to "boom")), play.replies)
    }

    @Test
    fun setMuteAndSetLoopAreAnsweredAtOnceAndDoNotTakeThePlace() {
        val play = call("playAsset", "asset" to "x.mp4")
        assertEquals(listOf<Any?>(true), call("setMute", "muted" to true).replies)
        assertEquals(listOf<Any?>(true), call("setLoop", "loop" to 100).replies)
        assertTrue(play.replies.isEmpty())
        router.onComplete()
        assertEquals(1, play.replies.size)
        assertEquals(listOf("startAsset:x.mp4", "setMute:true", "setLoop:100"), player.calls)
    }

    @Test
    fun theEndOfAClipAnswersOnceEvenWhenTheViewReportsItTwice() {
        val play = call("playPath", "path" to "/a.mp4")
        router.onComplete()
        router.onComplete()
        router.onFailed("late")
        assertEquals(1, play.replies.size)
    }

    @Test
    fun anUnknownCallIsAnsweredNotImplementedOnly() {
        assertEquals(listOf<Any?>("notImplemented"), call("nope").replies)
    }

    @Test
    fun aSecondPlayAnswersTheFirstAsSupersededBeforeItWaits() {
        val first = call("playPath", "path" to "/a.mp4")
        val second = call("playPath", "path" to "/b.mp4")
        assertEquals(listOf<Any?>(mapOf("status" to "failure", "errorMsg" to "superseded")), first.replies)
        assertTrue(second.replies.isEmpty())
        router.onComplete()
        assertEquals(listOf<Any?>(mapOf("status" to "complete")), second.replies)
        assertEquals("the first is answered once", 1, first.replies.size)
    }

    @Test
    fun disposeAnswersAWaitingPlayOnceAsDisposed() {
        val play = call("playPath", "path" to "/a.mp4")
        router.dispose()
        router.dispose()
        router.onComplete()
        assertEquals(listOf<Any?>(mapOf("status" to "failure", "errorMsg" to "disposed")), play.replies)
    }

    @Test
    fun disposeWithNothingWaitingAnswersNothing() {
        router.dispose()
        val stop = call("stop")
        assertEquals(listOf<Any?>(true), stop.replies)
    }
}
