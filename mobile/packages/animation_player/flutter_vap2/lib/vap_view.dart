import 'dart:io';

import 'package:flutter/foundation.dart' show visibleForTesting;
import 'package:flutter/services.dart';
import 'package:flutter/widgets.dart';

class VapView extends StatelessWidget {
  final int scaleType;
  final int? fps;
  final int? playLoop;
  final int contentMode;
  final bool muted;
  final ValueChanged<VapViewController>? onVapViewCreated;

  const VapView({
    Key? key,
    this.scaleType = 1,
    this.fps,
    this.playLoop,
    this.contentMode = 1,
    this.muted = false,
    this.onVapViewCreated,
  }) : super(key: key);

  /// Tests stand in for the platform view: it receives the creation params and
  /// the created callback, exactly what the native view would.
  @visibleForTesting
  static Widget Function(Map<String, dynamic> params, PlatformViewCreatedCallback onCreated)? debugViewBuilder;

  @override
  Widget build(BuildContext context) {
    Map<String, dynamic> creationParams = <String, dynamic>{
      'scaleType': scaleType,
      if (fps != null) 'fps': fps,
      if (playLoop != null) 'playLoop': playLoop,
      'contentMode': contentMode,
      if (muted) 'muted': true,
    };
    final debugBuilder = debugViewBuilder;
    if (debugBuilder != null) return debugBuilder(creationParams, _onPlatformViewCreated);
    if (Platform.isAndroid) {
      return AndroidView(
        viewType: "flutter_vap",
        onPlatformViewCreated: _onPlatformViewCreated,
        layoutDirection: TextDirection.ltr,
        creationParams: creationParams,
        creationParamsCodec: const StandardMessageCodec(),
      );
    } else if (Platform.isIOS) {
      return UiKitView(
        viewType: "flutter_vap",
        onPlatformViewCreated: _onPlatformViewCreated,
        layoutDirection: TextDirection.ltr,
        creationParams: creationParams,
        creationParamsCodec: const StandardMessageCodec(),
      );
    }
    return Container();
  }

  void _onPlatformViewCreated(int id) {
    if (onVapViewCreated == null) {
      return;
    }
    final MethodChannel channel = MethodChannel('flutter_vap_view_$id');
    onVapViewCreated?.call(VapViewController._(channel));
  }
}

class VapViewController {
  final MethodChannel _channel;

  VapViewController._(this._channel);

  /// A controller on a channel the caller owns (tests drive the widget with one).
  @visibleForTesting
  VapViewController.forChannel(this._channel);

  /// return: play error:       {"status": "failure", "errorMsg": ""}
  ///         play complete:    {"status": "complete"}
  Future<Map<dynamic, dynamic>> playPath(String path) async {
    return await _channel.invokeMethod('playPath', {"path": path});
  }

  Future<Map<dynamic, dynamic>> playAsset(String asset) async {
    return await _channel.invokeMethod('playAsset', {"asset": asset});
  }

  void stop() {
    _channel.invokeMethod('stop');
  }

  /// Silences (or restores) the clip's sound. The playing clip is not restarted.
  Future<void> setMute(bool muted) async {
    await _channel.invokeMethod('setMute', {"muted": muted});
  }

  /// How many times the next [playPath] plays (Android).
  Future<void> setLoop(int loop) async {
    await _channel.invokeMethod('setLoop', {"loop": loop});
  }
}
