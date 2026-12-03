package com.utd.web_view_native

import android.app.Activity
import android.content.Intent
import io.flutter.embedding.engine.plugins.FlutterPlugin
import io.flutter.embedding.engine.plugins.activity.ActivityAware
import io.flutter.embedding.engine.plugins.activity.ActivityPluginBinding
import io.flutter.plugin.common.MethodCall
import io.flutter.plugin.common.MethodChannel
import io.flutter.plugin.common.PluginRegistry

/**
 * The image chooser a web page's file input opens: `file_picker_channel` / `pickFile`
 * answers the content URI of the picked image, or null when nothing was picked.
 * Registered by Flutter's plugin registrant, so an app without the web_view
 * component carries none of it.
 */
class WebViewNativePlugin : FlutterPlugin, ActivityAware, MethodChannel.MethodCallHandler,
    PluginRegistry.ActivityResultListener {

    private companion object {
        const val CHANNEL = "file_picker_channel"
        const val PICK_FILE_REQUEST = 1001
    }

    private var channel: MethodChannel? = null
    private var binding: ActivityPluginBinding? = null
    private var pendingResult: MethodChannel.Result? = null

    override fun onAttachedToEngine(flutterPluginBinding: FlutterPlugin.FlutterPluginBinding) {
        channel = MethodChannel(flutterPluginBinding.binaryMessenger, CHANNEL).also {
            it.setMethodCallHandler(this)
        }
    }

    override fun onDetachedFromEngine(binding: FlutterPlugin.FlutterPluginBinding) {
        channel?.setMethodCallHandler(null)
        channel = null
    }

    override fun onAttachedToActivity(binding: ActivityPluginBinding) {
        this.binding = binding
        binding.addActivityResultListener(this)
    }

    override fun onDetachedFromActivityForConfigChanges() = onDetachedFromActivity()

    override fun onReattachedToActivityForConfigChanges(binding: ActivityPluginBinding) =
        onAttachedToActivity(binding)

    override fun onDetachedFromActivity() {
        binding?.removeActivityResultListener(this)
        binding = null
    }

    override fun onMethodCall(call: MethodCall, result: MethodChannel.Result) {
        val activity = binding?.activity
        if (call.method != "pickFile") {
            result.notImplemented()
            return
        }
        if (activity == null) {
            result.success(null)
            return
        }
        // Reply to any previous pending pick so its Result is never left
        // unanswered (and never replied to twice later).
        pendingResult?.success(null)
        pendingResult = result
        val intent = Intent(Intent.ACTION_GET_CONTENT)
        intent.type = "image/*"
        intent.addCategory(Intent.CATEGORY_OPENABLE)
        intent.putExtra(Intent.EXTRA_ALLOW_MULTIPLE, false)
        activity.startActivityForResult(Intent.createChooser(intent, "Select Image"), PICK_FILE_REQUEST)
    }

    override fun onActivityResult(requestCode: Int, resultCode: Int, data: Intent?): Boolean {
        if (requestCode != PICK_FILE_REQUEST) return false
        // Detach the pending result before replying so a duplicate delivery can
        // never reply to the same Result twice.
        val pending = pendingResult
        pendingResult = null
        if (resultCode == Activity.RESULT_OK && data != null) {
            pending?.success(data.data?.toString())
        } else {
            pending?.success(null)
        }
        return true
    }
}
