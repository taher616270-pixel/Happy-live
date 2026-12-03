import 'dart:io';

import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';
import 'package:general/src/core/ui/app_tokens.dart';
import 'package:general/src/core/utils/login_video_store.dart';
import 'package:video_player/video_player.dart';

/// The login screen's background video: loops silently, covers the
/// screen, with a light dim over it so the buttons stay readable.
///
/// Draws nothing until the file is ready, and again nothing if it cannot be
/// opened or is removed: the screen's own background is then exactly what it
/// was before this existed. It never delays the screen -- it only appears when
/// the video is playable.
class LoginVideoBackground extends StatefulWidget {
  const LoginVideoBackground({
    super.key,
    this.source,
    this.controllerFor = _fileController,
    this.onReadyChanged,
  });

  /// The local file to play, null for none. Defaults to [LoginVideoStore.current].
  final ValueListenable<String?>? source;

  /// Replaced in tests.
  final VideoPlayerController Function(File file) controllerFor;

  /// True while the video is on screen, false when the screen is back on its
  /// own background.
  final ValueChanged<bool>? onReadyChanged;

  static VideoPlayerController _fileController(File file) =>
      VideoPlayerController.file(
        file,
        videoPlayerOptions: VideoPlayerOptions(mixWithOthers: true),
      );


  @override
  State<LoginVideoBackground> createState() => _LoginVideoBackdropState();
}

class _LoginVideoBackdropState extends State<LoginVideoBackground> {
  late final ValueListenable<String?> _source;
  VideoPlayerController? _controller;
  String? _loadedPath;
  int _generation = 0;
  bool _ready = false;

  @override
  void initState() {
    super.initState();
    _source = widget.source ?? LoginVideoStore.current;
    _source.addListener(_onSource);
    _onSource();
  }

  @override
  void dispose() {
    _source.removeListener(_onSource);
    _generation++;
    _controller?.dispose();
    _controller = null;
    super.dispose();
  }

  void _setReady(bool value) {
    if (_ready == value) return;
    _ready = value;
    widget.onReadyChanged?.call(value);
    if (mounted) setState(() {});
  }

  void _onSource() {
    final path = _source.value;
    if (path == _loadedPath) return;
    _loadedPath = path;
    _load(path);
  }

  Future<void> _load(String? path) async {
    final generation = ++_generation;
    final old = _controller;
    _controller = null;
    _setReady(false);
    await old?.dispose();
    if (path == null || path.isEmpty) return;

    final controller = widget.controllerFor(File(path));
    try {
      await controller.initialize();
      await controller.setLooping(true);
      await controller.setVolume(0);
      if (!mounted || generation != _generation) {
        await controller.dispose();
        return;
      }
      _controller = controller;
      await controller.play();
      if (!mounted || generation != _generation) return;
      _setReady(true);
    } catch (e) {
      debugPrint('[LoginVideo] cannot play, keeping the screen background: $e');
      await controller.dispose();
      if (generation == _generation) {
        _controller = null;
        _setReady(false);
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final controller = _controller;
    if (!_ready || controller == null) return const SizedBox.shrink();

    final size = controller.value.size;
    return Stack(
      fit: StackFit.expand,
      children: [
        FittedBox(
          fit: BoxFit.cover,
          clipBehavior: Clip.hardEdge,
          child: SizedBox(
            width: size.width <= 0 ? 1 : size.width,
            height: size.height <= 0 ? 1 : size.height,
            child: VideoPlayer(controller),
          ),
        ),
        ColoredBox(color: AppRole.shadow(0.35)),
      ],
    );
  }
}
