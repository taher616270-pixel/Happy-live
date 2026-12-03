package com.example.alpha_player_plugin

import io.flutter.plugin.common.MethodCall
import io.flutter.plugin.common.MethodChannel
import org.junit.Assert.assertEquals
import org.junit.Test

/**
 * Every channel call gets exactly one reply: a second reply on the same Result is an IllegalStateException
 * ("Reply already submitted") that takes the app down.
 */
class AlphaPlayerViewCallTest {
    private val replies = mutableListOf<String>()

    private val result = object : MethodChannel.Result {
        override fun success(value: Any?) {
            replies.add("success")
        }

        override fun error(code: String, message: String?, details: Any?) {
            replies.add("error")
        }

        override fun notImplemented() {
            replies.add("notImplemented")
        }
    }

    /** The view without its constructor: no player and no channel, only the call handling under test. */
    private fun view(): AlphaPlayerView {
        val field = Class.forName("sun.misc.Unsafe").getDeclaredField("theUnsafe")
        field.isAccessible = true
        val unsafe = field.get(null)
        val allocate = unsafe.javaClass.getMethod("allocateInstance", Class::class.java)
        return allocate.invoke(unsafe, AlphaPlayerView::class.java) as AlphaPlayerView
    }

    @Test
    fun anUnknownMethodIsAnsweredNotImplementedOnly() {
        view().onMethodCall(MethodCall("stop", null), result)

        assertEquals(listOf("notImplemented"), replies)
    }

    @Test
    fun aKnownMethodIsAnsweredSuccessOnce() {
        view().onMethodCall(MethodCall("pause", null), result)
        view().onMethodCall(MethodCall("setMute", mapOf("muted" to true)), result)

        assertEquals(listOf("success", "success"), replies)
    }
}
