import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:general/src/core/base/animated_asset_renderers.dart';
import 'package:general/src/features/animated_media/animated_kind.dart';

/// A place frame of the Naddy Star podium: the owner's animated SVGA, stopped while the card is off the screen or the app is in the background, and the still picture when the clip
/// cannot be read (so the card never shows a bare picture).
class NuoAnimatedFrame extends StatefulWidget {
  const NuoAnimatedFrame({super.key, required this.svga, required this.still});

  final String svga;
  final String still;

  @override
  State<NuoAnimatedFrame> createState() => _NuoAnimatedFrameState();
}

class _NuoAnimatedFrameState extends State<NuoAnimatedFrame> {
  bool _readable = false;
  bool _asked = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_asked) return;
    _asked = true;
    DefaultAssetBundle.of(context).load(widget.svga).then((_) {
      if (mounted) setState(() => _readable = true);
    }, onError: (_) {});
  }

  @override
  Widget build(BuildContext context) => _readable
      ? AnimatedAsset(kind: AnimatedKind.svgaPlayer, request: AnimatedAssetRequest(assetPath: widget.svga, fit: BoxFit.fill, pauseWhenHidden: true))
      : Image.asset(widget.still, fit: BoxFit.fill, errorBuilder: (_, __, ___) => const SizedBox.shrink());
}
