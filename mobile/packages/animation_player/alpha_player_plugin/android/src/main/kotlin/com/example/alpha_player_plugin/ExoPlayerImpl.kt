package com.example.alpha_player_plugin

import android.content.Context
import android.net.Uri
import android.os.Handler
import android.util.Log
import android.view.Surface
import androidx.annotation.Keep
import com.google.android.exoplayer2.*
import com.google.android.exoplayer2.Player.*
import com.google.android.exoplayer2.video.VideoSize
import com.ss.ugc.android.alpha_player.model.VideoInfo
import com.ss.ugc.android.alpha_player.player.AbsPlayer
import com.ss.ugc.android.alpha_player.player.IMediaPlayer

/**
 * Created by pengboboer.
 * Date: 2023/3/28
 *
 * AlphaPlayer's PlayerController drives every [IMediaPlayer] method on its own "alpha-play-thread",
 * starting with [initMediaPlayer], which it only queues there when the controller is built. So the
 * ExoPlayer is created on that thread, later than the platform view, and belongs to that thread.
 * [setMuted] is the one call that comes from elsewhere (the Flutter channel, on the main thread):
 * it keeps the wish and hands it to the player's own thread, or to [initMediaPlayer] if there is no
 * player yet, so a mute that arrives first is neither lost nor a crash.
 */
class ExoPlayerImpl(
        private val context: Context,
        private val newPlayer: (Context) -> ExoPlayer = { ExoPlayer.Builder(it).build() },
        private val onPlayerThread: (ExoPlayer, Runnable) -> Unit = { player, task ->
            Handler(player.applicationLooper).post(task)
        },
) : AbsPlayer(context) {
    @Volatile
    private var exoPlayer: ExoPlayer? = null

    @Volatile
    private var muted: Boolean = false

    /** The controller calls the overrides below only between [initMediaPlayer] and [release]. */
    private val player: ExoPlayer
        get() = checkNotNull(exoPlayer) { "ExoPlayer used outside initMediaPlayer..release" }

    private var currVideoWidth: Int = 0
    private var currVideoHeight: Int = 0
    private var isLooping: Boolean = false

    private val exoPlayerListener: Player.Listener = object : Player.Listener {
        override fun onVideoSizeChanged(
                videoSize: VideoSize
        ) {
            currVideoWidth = videoSize.width
            currVideoHeight = videoSize.height
        }

        override fun onRenderedFirstFrame() {
            firstFrameListener?.onFirstFrame()
        }

        override fun onPlayerError(error: PlaybackException) {
            errorListener?.onError(0, 0, "ExoPlayer on error: " + Log.getStackTraceString(error))
        }

        @Deprecated("Deprecated in Java")
        override fun onPlayerStateChanged(playWhenReady: Boolean, playbackState: Int) {
            when (playbackState) {
                Player.STATE_READY -> {
                    if (playWhenReady) {
                        preparedListener?.onPrepared()
                    }
                }
                Player.STATE_ENDED -> {
                    completionListener?.onCompletion()
                }
                else -> {}
            }
        }
    }

    override fun initMediaPlayer() {
        val created = newPlayer(context)
        created.addListener(exoPlayerListener)
        created.repeatMode = REPEAT_MODE_ONE
        // Published before the mute is read: a setMuted racing with this either sees the player
        // and posts, or wrote its wish before this read.
        exoPlayer = created
        applyVolume(created)
    }

    override fun setDataSource(dataPath: String) {
        reset()
        val mediaItem = MediaItem.fromUri(Uri.parse(dataPath))
        player.setMediaItem(mediaItem)
    }

    override fun prepareAsync() {
        player.prepare()
        player.playWhenReady = true
    }

    override fun start() {
        player.play()
    }

    override fun pause() {
        player.playWhenReady = false
    }

    override fun stop() {
        player.stop()
    }

    override fun reset() {
        player.stop()
        player.clearMediaItems()
    }

    override fun release() {
        val released = exoPlayer ?: return
        exoPlayer = null
        released.release()
    }

    override fun setLooping(looping: Boolean) {
        this.isLooping = looping
        player.repeatMode = if (isLooping) REPEAT_MODE_ONE else REPEAT_MODE_OFF
    }

    /** Silent playback: the soundtrack of the clip is held at volume 0. Safe from any thread, at any time. */
    fun setMuted(muted: Boolean) {
        this.muted = muted
        val current = exoPlayer ?: return
        onPlayerThread(current, Runnable {
            if (exoPlayer === current) applyVolume(current)
        })
    }

    private fun applyVolume(target: ExoPlayer) {
        target.volume = if (muted) 0f else 1f
    }

    override fun setScreenOnWhilePlaying(onWhilePlaying: Boolean) {
    }

    override fun setSurface(surface: Surface) {
        player.setVideoSurface(surface)
    }

    override fun getVideoInfo(): VideoInfo {
        return VideoInfo(currVideoWidth, currVideoHeight)
    }

    override fun getPlayerType(): String {
        return "ExoPlayerImpl"
    }


}
