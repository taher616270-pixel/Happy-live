import 'dart:io';
import 'dart:typed_data';

import 'package:flutter/widgets.dart';
import 'package:general/src/core/base/slot_registry.dart';
import 'package:general/src/core/utils/url_extension.dart';
import 'package:general/src/core/widgets/image_view_widget.dart';

/// What a screen asks an animated asset to draw. A renderer reads the fields
/// that mean something to its kind and ignores the rest.
class AnimatedAssetRequest {
  const AnimatedAssetRequest({
    this.url,
    this.width,
    this.height,
    this.fit,
    this.radius,
    this.shape,
    this.loop = true,
    this.playOnce = false,
    this.pauseWhenHidden = false,
    this.detectError,
    this.hideStates = true,
    this.hideLoadingAndError = true,
    this.assetPath,
    this.file,
    this.isPlaying = true,
    this.isPhoto = false,
    this.pngImg,
    this.onFinished,
    this.muted = false,
    this.soundOnce = false,
    this.type,
    this.bytes,
  });

  final String? url;
  final double? width;
  final double? height;
  final BoxFit? fit;
  final double? radius;
  final BoxShape? shape;
  final bool loop;
  final bool playOnce;
  final bool pauseWhenHidden;
  final VoidCallback? detectError;
  final bool hideStates;
  final bool hideLoadingAndError;
  final String? assetPath;
  final File? file;
  final bool isPlaying;
  final bool isPhoto;
  final String? pngImg;

  /// Runs once when a one-shot clip ends (the players that can tell).
  final VoidCallback? onFinished;

  /// Silent playback for the kinds that carry sound.
  final bool muted;

  /// Sound for the first pass only: a looping clip goes silent once it has
  /// played through and keeps moving. Ignored when [muted] or one-shot.
  final bool soundOnce;

  /// The name the backend gave the asset (`anim_type` / `image_type`), when it said.
  final String? type;

  /// The first bytes of the file, when the screen holds them.
  final Uint8List? bytes;

  /// Where the asset is read from.
  String? get source => url ?? file?.path ?? assetPath;

  /// True for a file or an app asset (not an address).
  bool get isLocal => file != null || assetPath != null;
}

class AnimatedAssetRenderer implements SlotEntry {
  const AnimatedAssetRenderer({
    required this.id,
    required this.kind,
    required this.build,
    this.matches,
    this.extensions = const {},
    this.feature,
    this.order = 0,
  });

  @override
  final String id;
  @override
  final int order;
  @override
  final String? feature;

  /// The name the renderer is asked for by ([AnimatedAsset.kind]); a free
  /// string the registering component owns.
  final String kind;

  /// File extensions (lower case, no dot) this renderer draws when a plain
  /// image address ends in one of them.
  final Set<String> extensions;

  /// True when this renderer draws [request] chosen by what the request holds
  /// ([AnimatedAsset.auto]); the first renderer (by `order`) that says yes wins.
  final bool Function(AnimatedAssetRequest request)? matches;
  final Widget Function(BuildContext context, AnimatedAssetRequest request) build;
}

/// Filled by whatever plays animations (the animation_player component). With
/// nothing registered an [AnimatedAsset] draws an empty box of its size.
final SlotRegistry<AnimatedAssetRenderer> animatedAssetRenderers =
    SlotRegistry<AnimatedAssetRenderer>('asset.animated');

AnimatedAssetRenderer? animatedRendererFor(String kind) {
  for (final r in animatedAssetRenderers.visible()) {
    if (r.kind == kind) return r;
  }
  return null;
}

/// The renderer that draws files ending in the extension of [url], if any.
AnimatedAssetRenderer? animatedRendererForUrl(String url) {
  final ext = assetUrlExtension(url);
  if (ext.isEmpty) return null;
  for (final r in animatedAssetRenderers.visible()) {
    if (r.extensions.contains(ext)) return r;
  }
  return null;
}

/// The renderer that claims [request] (its `matches`), or null: nothing is
/// installed that draws it, and a screen shows the still picture.
AnimatedAssetRenderer? animatedRendererForRequest(AnimatedAssetRequest request) {
  for (final r in animatedAssetRenderers.visible()) {
    final m = r.matches;
    if (m != null && m(request)) return r;
  }
  return null;
}

/// Draws [request] with the renderer registered for [kind]. Screens that hold
/// a url, a file or the bytes and do not know what it is use [AnimatedAsset.auto].
class AnimatedAsset extends StatelessWidget {
  const AnimatedAsset({super.key, required String this.kind, required this.request});

  const AnimatedAsset._auto({super.key, required this.request}) : kind = null;

  /// The one entry for any animation or image: the renderer that claims the
  /// asset (by the backend's [type], the file's header [bytes] or its
  /// extension) draws it; [kind] names a renderer to force. With no renderer
  /// installed, or none that claims it, the still image is drawn. [size] sets
  /// both sides. A clip plays once when [loop] is false and then calls
  /// [onFinished] (where the player can tell).
  factory AnimatedAsset.auto({
    Key? key,
    String? kind,
    String? url,
    File? file,
    String? assetPath,
    Uint8List? bytes,
    String? type,
    double? size,
    double? width,
    double? height,
    BoxFit? fit,
    bool loop = true,
    VoidCallback? onFinished,
    VoidCallback? onError,
    bool pauseWhenHidden = false,
    bool muted = false,
    bool soundOnce = false,
    double? radius,
    BoxShape? shape,
  }) {
    final request = AnimatedAssetRequest(
      url: url ?? file?.path ?? assetPath,
      file: file,
      assetPath: assetPath,
      type: type,
      bytes: bytes,
      width: width ?? size,
      height: height ?? size,
      fit: fit,
      loop: loop,
      playOnce: !loop,
      onFinished: onFinished,
      detectError: onError,
      pauseWhenHidden: pauseWhenHidden,
      muted: muted,
      soundOnce: soundOnce,
      radius: radius,
      shape: shape,
    );
    return kind == null
        ? AnimatedAsset._auto(key: key, request: request)
        : AnimatedAsset(key: key, kind: kind, request: request);
  }

  /// The renderer asked for; null when the request picks it.
  final String? kind;
  final AnimatedAssetRequest request;

  @override
  Widget build(BuildContext context) {
    final named = kind;
    if (named != null) {
      final renderer = animatedRendererFor(named);
      if (renderer == null) {
        return SizedBox(width: request.width, height: request.height);
      }
      return renderer.build(context, request);
    }
    final renderer = animatedRendererForRequest(request);
    if (renderer != null) return renderer.build(context, request);
    // An app asset nobody animates is a picture bundled in the app, never an address: asking the image widget would read the path as a link.
    final asset = request.assetPath;
    if (asset != null) {
      return Image.asset(
        asset,
        width: request.width,
        height: request.height,
        fit: request.fit ?? BoxFit.cover,
        errorBuilder: (_, __, ___) => SizedBox(width: request.width, height: request.height),
      );
    }
    return ImageViewWidget(
      url: request.source ?? '',
      width: request.width,
      height: request.height,
      boxFit: request.fit,
      radius: request.radius,
      shape: request.shape,
      detectError: request.detectError,
      hideStates: request.hideStates,
      isStopLoadingAndError: request.hideLoadingAndError,
    );
  }
}
