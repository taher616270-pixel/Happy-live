part of 'package:general/src/features/messages/presentation/messages/view/messages_page.dart';

class MessageVideoWidget extends StatefulWidget {
  const MessageVideoWidget({
    super.key,
    required this.entity,
    required this.params,
  });

  final MessagesEntity entity;
  final MessagesParameter params;

  @override
  State<MessageVideoWidget> createState() => MessageVideoWidgetState();
}

class MessageVideoWidgetState extends State<MessageVideoWidget> {
  VideoPlayerController? _controller;
  late ValueNotifier<bool> isPlaying;
  late ValueNotifier<double> videoSeeker;
  late ValueNotifier<bool> isControllerReady;
  final ValueNotifier<_VideoOpening> _opening = ValueNotifier<_VideoOpening>(_VideoOpening.idle);

  String get _videoKey =>
      '${widget.entity.id}_${widget.entity.albums?.file ?? widget.entity.albums?.videoFile?.path ?? ''}';
  String? _currentVideoKey;

  Future<void>? _initFuture;
  bool _disposed = false;


  void _openFullScreenVideo() async {
    if (_opening.value == _VideoOpening.loading) return;
    if (_controller == null || !_controller!.value.isInitialized) {
      _opening.value = _VideoOpening.loading;
      await _initializeController();
    }

    if (_controller == null || !_controller!.value.isInitialized) {
      Methods.printLog('Video controller failed to initialize');
      if (mounted && !_disposed) _opening.value = _VideoOpening.failed;
      return;
    }

    if (!mounted) return;
    _opening.value = _VideoOpening.idle;

    AppDialog.open(
      context: context,
      barrierColor: AppRole.fixedDarkBg.withValues(alpha: 0.9),
      builder: (dialogContext) {
        _playVideoWithDelay();
        return StatefulBuilder(
          builder: (context, setState) {
            return Dialog(
              backgroundColor: AppRole.fixedDarkBg,
              insetPadding: EdgeInsets.zero,
              child: PopScope(
                canPop: false,
                onPopInvokedWithResult: (didPop, result) async {
                  if (didPop) return;
                  bool shouldPop = await _handleWillPop();
                  if (shouldPop) {
                    Navigator.of(dialogContext).pop(result);
                  }
                },
                child: Stack(
                  children: [
                    if (_controller != null && _controller!.value.isInitialized)
                      GestureDetector(
                        onTap: _toggleVideoPlayback,
                        child: SizedBox.expand(
                          child: FittedBox(
                            fit: BoxFit.cover,
                            child: SizedBox(
                              width: _controller!.value.size.width,
                              height: _controller!.value.size.height,
                              child: VideoPlayer(_controller!),
                            ),
                          ),
                        ),
                      ),

                    _buildCloseButton(dialogContext),

                    _buildPlayButton(),
                    if (_controller != null && _controller!.value.isInitialized)
                      Positioned(
                        bottom: 20,
                        left: 20,
                        right: 20,
                        child: ValueListenableBuilder<double>(
                          valueListenable: videoSeeker,
                          builder: (context, value, child) {
                            final maxDuration = _controller
                                    ?.value.duration.inSeconds
                                    .toDouble() ??
                                1.0;
                            final clampedValue = value.clamp(0.0, maxDuration);
                            return Row(
                              children: [
                                TextWidget(
                                  formatDurationFromDouble(clampedValue),
                                  style: context.bodyMedium.w400.colorExt(
                                      ColorManager.textPrimary
                                          .withValues(alpha: (0.8))),
                                ),
                                Expanded(
                                  child: Slider(
                                    value: clampedValue,
                                    min: 0,
                                    max: maxDuration,
                                    activeColor: AppRole.fixedAccent,
                                    inactiveColor:
                                        AppRole.fixedDarkText.withValues(alpha: 0.5),
                                    onChanged: (newValue) {
                                      videoSeeker.value = newValue;
                                      _controller?.seekTo(
                                          Duration(seconds: newValue.toInt()));
                                    },
                                  ),
                                ),
                                TextWidget(
                                  formatDuration(
                                      widget.entity.albums?.duration ?? ''),
                                  style: context.bodyMedium.w400.colorExt(
                                      ColorManager.textPrimary
                                          .withValues(alpha: (0.8))),
                                ),
                              ],
                            );
                          },
                        ),
                      ),
                  ],
                ),
              ),
            );
          },
        );
      },
    );

    isPlaying.value = true;
  }

  void _playVideoWithDelay() {
    Future.delayed(const Duration(milliseconds: 300), () {
      if (_disposed || !mounted) return;
      final c = _controller;
      if (c != null && c.value.isInitialized) {
        c.play();
      }
    });
  }

  Future<bool> _handleWillPop() async {
    _controller?.pause();
    _disposeController();
    isControllerReady.value = false;
    return true;
  }

  void _toggleVideoPlayback() async {
    if (_controller == null || !_controller!.value.isInitialized) return;

    if (_controller!.value.isBuffering) {
      Methods.printLog('Video is buffering, waiting...');
      return;
    }

    if (_controller!.value.isPlaying) {
      Methods.printLog('Pausing video...');
      await _controller!.pause();
      isPlaying.value = false;
    } else {
      Methods.printLog('Playing video...');
      await _controller!.play();
      isPlaying.value = true;
    }
  }

  Widget _buildCloseButton(BuildContext dialogContext) {
    return Positioned(
      top: 10,
      right: 20,
      child: IconButton(
        icon: Icon(Icons.close, color: AppRole.fixedDarkText, size: 30),
        onPressed: () {
          _controller?.pause();
          Navigator.pop(dialogContext);
          _disposeController();
          isControllerReady.value = false;
        },
      ),
    );
  }

  Widget _buildPlayButton() {
    return Center(
      child: GestureDetector(
        onTap: _toggleVideoPlayback,
        child: ValueListenableBuilder<bool>(
          valueListenable: isPlaying,
          builder: (context, isPlaying, child) {
            return isPlaying
                ? const SizedBox()
                : Icon(Icons.play_arrow, size: 80, color: AppRole.fixedDarkText);
          },
        ),
      ),
    );
  }

  @override
  void initState() {
    super.initState();
    isPlaying = ValueNotifier<bool>(true);
    videoSeeker = ValueNotifier<double>(0.0);
    isControllerReady = ValueNotifier<bool>(false);
    _currentVideoKey = _videoKey;
  }

  @override
  void didUpdateWidget(covariant MessageVideoWidget oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (_videoKey != _currentVideoKey) {
      _currentVideoKey = _videoKey;
      videoSeeker.value = 0.0;
      isPlaying.value = true;
      isControllerReady.value = false;
      _disposeController();
    }
  }

  @override
  void dispose() {
    _disposed = true;
    final pending = _initFuture;
    if (pending != null) {
      pending.whenComplete(_disposeController);
    } else {
      _disposeController();
    }
    isPlaying.dispose();
    videoSeeker.dispose();
    isControllerReady.dispose();
    _opening.dispose();

    super.dispose();
  }

  void _onControllerTick() {
    final c = _controller;
    if (c != null && c.value.isPlaying) {
      videoSeeker.value = c.value.position.inSeconds.toDouble();
    }
  }

  void _disposeController() {
    final c = _controller;
    _controller = null;
    if (c == null) return;
    c.removeListener(_onControllerTick);
    c.dispose();
  }

  Future<void> _initializeController() {
    return _initFuture ??= _doInitializeController().whenComplete(() {
      _initFuture = null;
    });
  }

  Future<void> _doInitializeController() async {
    VideoPlayerController? controller;
    try {
      _disposeController();
      isControllerReady.value = false;

      final albums = widget.entity.albums;
      if (albums == null) {
        Methods.printLog('Video albums is null, cannot initialize controller');
        return;
      }

      final hasNetworkFile = albums.file != null && albums.file!.isNotEmpty;
      final hasLocalFile = albums.videoFile != null;

      final downloaded = hasNetworkFile ? ChatMediaStore.instance.localSync(albums.file!) : null;
      if (downloaded != null) {
        controller = VideoPlayerController.file(downloaded);
      } else if (hasLocalFile) {
        controller = VideoPlayerController.file(albums.videoFile!);
      } else {
        Methods.printLog('No valid video source found');
        return;
      }

      await controller.initialize();

      if (_disposed || !mounted) {
        await controller.dispose();
        return;
      }

      _controller = controller;
      controller.addListener(_onControllerTick);
      isControllerReady.value = true;
    } catch (e) {
      Methods.printLog('Error initializing video controller: $e');
      if (!identical(controller, _controller)) {
        unawaited(controller?.dispose().then((_) {}, onError: (_) {}) ?? Future<void>.value());
      }
      if (mounted && !_disposed) isControllerReady.value = false;
    }
  }

  static Duration? _lengthOf(String? raw) {
    if (raw == null || raw.isEmpty) return null;
    final p = raw.split(':');
    int n(int i) => int.tryParse(p[i].split('.')[0]) ?? 0;
    if (p.length == 3) return Duration(hours: n(0), minutes: n(1), seconds: n(2));
    if (p.length == 2) return Duration(minutes: n(0), seconds: n(1));
    return null;
  }

  @override
  Widget build(BuildContext context) {
    final double width = ScreenUtil().screenWidth * 0.6;
    final double height = ScreenUtil().screenHeight * 0.4;
    final albums = widget.entity.albums;
    final received = (albums?.file ?? '').isNotEmpty && albums?.videoFile == null;
    Widget tile(File? _) => SizedBox(
        width: width,
        height: height,
        child: Stack(
          children: [
            AppVideoTile(
              aspectRatio: width / height,
              thumbnail: _buildVideoThumbnail(double.infinity, double.infinity, false),
              duration: _lengthOf(widget.entity.albums?.duration),
              onPlay: _openFullScreenVideo,
              semanticLabel: ChatStrings.video.tr(),
            ),
            if (_isUploading(widget.entity)) Positioned.fill(child: _UploadOverlay(entity: widget.entity)),
            Positioned.fill(
              child: ValueListenableBuilder<_VideoOpening>(
                valueListenable: _opening,
                builder: (context, opening, _) => switch (opening) {
                  _VideoOpening.idle => const SizedBox.shrink(),
                  _VideoOpening.loading => ColoredBox(
                      key: const ValueKey('video_open_loading'),
                      color: AppRole.coverGlass,
                      child: const Center(child: AppLoading()),
                    ),
                  _VideoOpening.failed => GestureDetector(
                      key: const ValueKey('video_open_failed'),
                      behavior: HitTestBehavior.opaque,
                      onTap: _openFullScreenVideo,
                      child: ColoredBox(
                        color: AppRole.coverGlass,
                        child: Center(
                          child: Column(
                            mainAxisSize: MainAxisSize.min,
                            children: [
                              Icon(Icons.refresh_rounded, color: AppRole.fixedDarkText, size: 36.w),
                              SizedBox(height: AppSpace.xs.h),
                              Text(ChatStrings.tryAgain, style: context.bodySmall.colorExt(AppRole.fixedDarkText)),
                            ],
                          ),
                        ),
                      ),
                    ),
                },
              ),
            ),
          ],
        ));
    return _MessageShell(
      entity: widget.entity,
      params: widget.params,
      padded: false,
      child: received
          ? MediaDownloadGate(
              key: ValueKey('video_${albums!.file}'),
              url: albums.file!,
              kind: ChatMediaKind.video,
              width: width,
              height: height,
              previewUrl: albums.firstFrame,
              builder: (_, file) => tile(file),
            )
          : tile(null),
    );
  }

  Widget _buildVideoThumbnail(double width, double height, bool isMe) {
    final albums = widget.entity.albums;
    if (albums?.firstFrameFile != null) {
      return Image.file(albums!.firstFrameFile!, width: width, height: height, fit: BoxFit.cover);
    }
    if ((albums?.firstFrame ?? '').isNotEmpty) {
      return ImageViewWidget(
        url: EndPoints.getImage(albums!.firstFrame),
        width: width,
        height: height,
      );
    }
    final source = albums?.videoFile?.path ?? EndPoints.getImage(albums?.file);
    return _GeneratedFrame(source: source, width: width, height: height);
  }
}

class _GeneratedFrame extends StatefulWidget {
  const _GeneratedFrame({required this.source, required this.width, required this.height});

  final String source;
  final double width;
  final double height;

  @override
  State<_GeneratedFrame> createState() => _GeneratedFrameState();
}

class _GeneratedFrameState extends State<_GeneratedFrame> {
  File? _frame;

  @override
  void initState() {
    super.initState();
    _cut();
  }

  @override
  void didUpdateWidget(covariant _GeneratedFrame old) {
    super.didUpdateWidget(old);
    if (old.source != widget.source) {
      _frame = null;
      _cut();
    }
  }

  Future<void> _cut() async {
    if (widget.source.isEmpty) return;
    final frame = await VideoFrames.of(widget.source);
    if (mounted && frame != null) setState(() => _frame = frame);
  }

  @override
  Widget build(BuildContext context) {
    final frame = _frame;
    if (frame == null) {
      return SizedBox(width: widget.width, height: widget.height, child: ColoredBox(color: AppRole.fixedDarkBg));
    }
    return Image.file(frame, width: widget.width, height: widget.height, fit: BoxFit.cover);
  }
}

enum _VideoOpening { idle, loading, failed }
