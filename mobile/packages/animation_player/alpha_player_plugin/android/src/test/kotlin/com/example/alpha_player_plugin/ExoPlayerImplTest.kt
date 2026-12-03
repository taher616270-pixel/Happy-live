package com.example.alpha_player_plugin

import android.content.ContextWrapper
import com.google.android.exoplayer2.ExoPlayer
import org.junit.Assert.assertEquals
import org.junit.Test
import java.lang.reflect.Proxy

/**
 * Tego Crashlytics e7aeb743: "start" carries the mute, and the channel delivered it on the main thread
 * before the controller's alpha-play-thread had built the ExoPlayer (lateinit not initialized).
 */
class ExoPlayerImplTest {
    private val context = ContextWrapper(null)

    /** Every setVolume the player received. */
    private val volumes = mutableListOf<Float>()

    private val fakePlayer: ExoPlayer = Proxy.newProxyInstance(
            ExoPlayer::class.java.classLoader, arrayOf(ExoPlayer::class.java)
    ) { _, method, args ->
        if (method.name == "setVolume") volumes.add(args!![0] as Float)
        when (method.returnType) {
            java.lang.Boolean.TYPE -> false
            Integer.TYPE -> 0
            java.lang.Long.TYPE -> 0L
            java.lang.Float.TYPE -> 0f
            else -> null
        }
    } as ExoPlayer

    /** Tasks handed to the player's thread, run only when the test says so. */
    private val playerThread = mutableListOf<Runnable>()

    private fun impl() = ExoPlayerImpl(context, { fakePlayer }, { _, task -> playerThread.add(task) })

    private fun runPlayerThread() {
        val tasks = playerThread.toList()
        playerThread.clear()
        tasks.forEach { it.run() }
    }

    @Test
    fun muteBeforeThePlayerExistsDoesNotThrow() {
        ExoPlayerImpl(context).setMuted(true)
    }

    @Test
    fun muteBeforeThePlayerExistsIsAppliedWhenItIsBuilt() {
        val impl = impl()
        impl.setMuted(true)
        assertEquals(emptyList<Float>(), volumes)

        impl.initMediaPlayer()

        assertEquals(listOf(0f), volumes)
        assertEquals(0, playerThread.size)
    }

    @Test
    fun withoutAMuteThePlayerIsBuiltAudible() {
        impl().initMediaPlayer()

        assertEquals(listOf(1f), volumes)
    }

    @Test
    fun muteOnALivePlayerRunsOnThePlayersThread() {
        val impl = impl()
        impl.initMediaPlayer()
        volumes.clear()

        impl.setMuted(true)
        assertEquals("not applied on the caller's thread", emptyList<Float>(), volumes)

        runPlayerThread()
        assertEquals(listOf(0f), volumes)

        impl.setMuted(false)
        runPlayerThread()
        assertEquals(listOf(0f, 1f), volumes)
    }

    @Test
    fun muteAfterReleaseIsDropped() {
        val impl = impl()
        impl.initMediaPlayer()
        impl.release()
        volumes.clear()

        impl.setMuted(true)
        runPlayerThread()

        assertEquals(emptyList<Float>(), volumes)
    }

    @Test
    fun muteQueuedBeforeReleaseDoesNotTouchTheReleasedPlayer() {
        val impl = impl()
        impl.initMediaPlayer()
        volumes.clear()

        impl.setMuted(true)
        impl.release()
        runPlayerThread()

        assertEquals(emptyList<Float>(), volumes)
    }
}
