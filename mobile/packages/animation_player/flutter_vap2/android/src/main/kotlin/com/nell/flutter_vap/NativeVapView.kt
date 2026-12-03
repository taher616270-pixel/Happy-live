package com.nell.flutter_vap

import android.content.Context
import android.view.View
import com.tencent.qgame.animplayer.AnimConfig
import com.tencent.qgame.animplayer.AnimView
import com.tencent.qgame.animplayer.inter.IAnimListener
import com.tencent.qgame.animplayer.util.ScaleType
import io.flutter.embedding.engine.plugins.FlutterPlugin
import io.flutter.plugin.common.BinaryMessenger
import io.flutter.plugin.common.MethodCall
import io.flutter.plugin.common.MethodChannel
import io.flutter.plugin.platform.PlatformView
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.GlobalScope
import kotlinx.coroutines.launch
import java.io.File


internal class NativeVapView(
    private val flutterAssets: FlutterPlugin.FlutterAssets,
    binaryMessenger: BinaryMessenger,
    private val context: Context,
    id: Int,
    creationParams: Map<*, *>?
) : MethodChannel.MethodCallHandler, PlatformView {

    private val vapView: AnimView = AnimView(context)
    private var channel: MethodChannel
    private val router = VapCallRouter(object : VapPlayer {
        override fun startFile(path: String) = vapView.startPlay(File(path))
        override fun startAsset(asset: String) = vapView.startPlay(context.assets, flutterAssets.getAssetFilePathByName(asset))
        override fun stop() = vapView.stopPlay()
        override fun setMute(muted: Boolean) = vapView.setMute(muted)
        override fun setLoop(loop: Int) = vapView.setLoop(loop)
    })

    init {
        var scaleType = ScaleType.FIT_CENTER
        var fps: Int? = null
        var playLoop: Int? = null
        var muted = false
        creationParams?.let { params ->
            if (params.containsKey("scaleType")) {
                val index = (params["scaleType"] as? Int) ?: 1
                scaleType = ScaleType.values()[index]
            }
            if (params.containsKey("fps")) {
                fps = params["fps"] as? Int
            }
            if (params.containsKey("playLoop")) {
                playLoop = params["playLoop"] as? Int
            }
            muted = (params["muted"] as? Boolean) ?: false
        }
        vapView.setScaleType(scaleType)
        fps?.let { vapView.setFps(it) }
        playLoop?.let { vapView.setLoop(it) }
        if (muted) vapView.setMute(true)
        vapView.setAnimListener(object : IAnimListener {
            override fun onFailed(errorType: Int, errorMsg: String?) {
                GlobalScope.launch(Dispatchers.Main) { router.onFailed(errorMsg) }
            }

            override fun onVideoComplete() {
                GlobalScope.launch(Dispatchers.Main) { router.onComplete() }
            }

            override fun onVideoDestroy() {

            }

            override fun onVideoRender(frameIndex: Int, config: AnimConfig?) {
            }

            override fun onVideoStart() {
            }

        })
        channel = MethodChannel(binaryMessenger, "flutter_vap_view_$id")
        channel.setMethodCallHandler(this)
    }

    override fun getView(): View {
        return vapView
    }

    override fun dispose() {
        channel.setMethodCallHandler(null)
        router.dispose()

    }

    override fun onMethodCall(call: MethodCall, result: MethodChannel.Result) = router.onMethodCall(call, result)

}
