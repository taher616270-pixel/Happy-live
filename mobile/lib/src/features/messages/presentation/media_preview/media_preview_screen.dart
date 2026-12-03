import 'dart:async';
import 'dart:io';
import 'dart:ui' as ui;

import 'package:flutter_video_thumbnail_plus/flutter_video_thumbnail_plus.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/chats/chats_constants.dart';
import 'package:general/src/features/chats/chat_strings.dart';
import 'package:image_cropper/image_cropper.dart';
import 'package:path_provider/path_provider.dart';
import 'package:video_trimmer/video_trimmer.dart';

class MediaPreviewResult {
  const MediaPreviewResult({
    required this.file,
    required this.isVideo,
    this.caption,
    this.thumb,
    this.duration,
  });

  final File file;
  final bool isVideo;
  final String? caption;
  final File? thumb;
  final Duration? duration;
}

bool trimChangesVideo({required double startMs, required double endMs, required Duration total}) {
  if (endMs <= 0) return false;
  const slack = 300.0;
  return startMs > slack || endMs < total.inMilliseconds - slack;
}

class MediaPreviewScreen extends StatefulWidget {
  const MediaPreviewScreen({super.key, required this.file, required this.isVideo});

  final File file;
  final bool isVideo;

  static Future<MediaPreviewResult?> open(BuildContext context, {required File file, required bool isVideo}) =>
      Navigator.of(context, rootNavigator: true).push<MediaPreviewResult>(
        MaterialPageRoute(
          fullscreenDialog: true,
          builder: (_) => MediaPreviewScreen(file: file, isVideo: isVideo),
        ),
      );

  @override
  State<MediaPreviewScreen> createState() => _MediaPreviewScreenState();
}

class _MediaPreviewScreenState extends State<MediaPreviewScreen> {
  static const Duration _maxVideo = Duration(seconds: 120);

  final TextEditingController _caption = TextEditingController();
  final Trimmer _trimmer = Trimmer();
  StreamSubscription<TrimmerEvent>? _trimmerEvents;

  late File _file = widget.file;
  bool _ready = false;
  bool _busy = false;
  double _startMs = 0;
  double _endMs = 0;

  @override
  void initState() {
    super.initState();
    if (widget.isVideo) {
      _trimmerEvents = _trimmer.eventStream.listen((event) {
        if (event == TrimmerEvent.initialized && mounted) setState(() => _ready = true);
      });
      WidgetsBinding.instance.addPostFrameCallback((_) => _loadVideo());
    } else {
      _ready = true;
    }
  }

  @override
  void dispose() {
    _trimmerEvents?.cancel();
    _trimmer.dispose();
    _caption.dispose();
    super.dispose();
  }

  Future<void> _loadVideo() async {
    try {
      await _trimmer.loadVideo(videoFile: widget.file);
    } catch (e, s) {
      Methods.recordNonFatal(e, s, reason: 'Chat video preview failed to open');
      if (!mounted) return;
      AppToast.error(context, ChatStrings.mediaOpenFailed.tr());
      Navigator.of(context).pop();
    }
  }

  Duration get _total => _trimmer.videoPlayerController?.value.duration ?? Duration.zero;

  Future<void> _crop() async {
    try {
      final cropped = await ImageCropper().cropImage(
        sourcePath: _file.path,
        maxWidth: 2048,
        maxHeight: 2048,
        compressFormat: ImageCompressFormat.jpg,
        uiSettings: [
          AndroidUiSettings(
            toolbarTitle: ChatStrings.cropPhoto.tr(),
            toolbarColor: AppRole.fixedDarkSurface,
            toolbarWidgetColor: AppRole.fixedDarkText,
            initAspectRatio: CropAspectRatioPreset.original,
            lockAspectRatio: false,
            hideBottomControls: true,
          ),
          IOSUiSettings(title: ChatStrings.cropPhoto.tr(), aspectRatioLockEnabled: false),
        ],
      );
      if (cropped != null && mounted) setState(() => _file = File(cropped.path));
    } catch (e, s) {
      Methods.recordNonFatal(e, s, reason: 'Chat photo crop failed');
      if (mounted) AppToast.error(context, ChatStrings.mediaOpenFailed.tr());
    }
  }

  Future<File?> _firstFrame(File video) async {
    try {
      final dir = await getTemporaryDirectory();
      final path = await FlutterVideoThumbnailPlus.thumbnailFile(
        video: video.path,
        thumbnailPath: dir.path,
        imageFormat: ImageFormat.jpeg,
        maxHeight: 480,
        quality: 75,
      );
      return path == null ? null : File(path);
    } catch (e, s) {
      Methods.recordNonFatal(e, s, reason: 'Chat video first frame failed');
      return null;
    }
  }

  Future<void> _send() async {
    if (_busy || !_ready) return;
    final caption = _caption.text.trim();
    setState(() => _busy = true);
    try {
      if (!widget.isVideo) {
        _finish(MediaPreviewResult(file: _file, isVideo: false, caption: caption));
        return;
      }
      var video = widget.file;
      var duration = _total;
      if (trimChangesVideo(startMs: _startMs, endMs: _endMs, total: _total)) {
        final trimmed = await _trim();
        if (trimmed == null) {
          if (mounted) {
            AppToast.error(context, ChatStrings.trimFailed.tr());
            setState(() => _busy = false);
          }
          return;
        }
        video = File(trimmed);
        duration = Duration(milliseconds: (_endMs - _startMs).round());
      }
      if (duration > _maxVideo) {
        if (mounted) {
          AppToast.error(context, ChatStrings.largeVideo.tr());
          setState(() => _busy = false);
        }
        return;
      }
      final thumb = await _firstFrame(video);
      _finish(MediaPreviewResult(file: video, isVideo: true, caption: caption, thumb: thumb, duration: duration));
    } catch (e, s) {
      Methods.recordNonFatal(e, s, reason: 'Chat media preview send failed');
      if (mounted) {
        AppToast.error(context, ChatStrings.trimFailed.tr());
        setState(() => _busy = false);
      }
    }
  }

  Future<String?> _trim() {
    final done = Completer<String?>();
    _trimmer.saveTrimmedVideo(
      startValue: _startMs,
      endValue: _endMs,
      onSave: (path) {
        if (!done.isCompleted) done.complete(path);
      },
    ).catchError((Object e, StackTrace s) {
      Methods.recordNonFatal(e, s, reason: 'Chat video trim failed');
      if (!done.isCompleted) done.complete(null);
    });
    return done.future;
  }

  void _finish(MediaPreviewResult result) {
    if (mounted) Navigator.of(context).pop(result);
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: AppRole.fixedDarkBg,
      resizeToAvoidBottomInset: true,
      body: SafeArea(
        child: Column(
          children: [
            _topBar(),
            Expanded(child: _viewer()),
            if (widget.isVideo && _ready) _trimBar(),
            _captionBar(),
          ],
        ),
      ),
    );
  }

  Widget _topBar() {
    return Padding(
      padding: EdgeInsets.symmetric(horizontal: AppSpace.sm.w, vertical: AppSpace.xs.h),
      child: Row(
        children: [
          IconButton(
            key: const ValueKey('preview_close'),
            onPressed: _busy ? null : () => Navigator.of(context).pop(),
            icon: Icon(Icons.close, color: AppRole.fixedDarkText),
          ),
          const Spacer(),
          if (!widget.isVideo)
            IconButton(
              key: const ValueKey('preview_crop'),
              tooltip: ChatStrings.cropPhoto.tr(),
              onPressed: _busy ? null : _crop,
              icon: Icon(Icons.crop_rotate, color: AppRole.fixedDarkText),
            ),
        ],
      ),
    );
  }

  Widget _viewer() {
    if (widget.isVideo) {
      return Stack(
        alignment: Alignment.center,
        children: [
          VideoViewer(trimmer: _trimmer),
          if (!_ready) const AppLoading(),
        ],
      );
    }
    return InteractiveViewer(
      child: Center(
        child: Image.file(_file, key: ValueKey(_file.path), fit: BoxFit.contain),
      ),
    );
  }

  Widget _trimBar() {
    return Padding(
      padding: EdgeInsets.symmetric(horizontal: AppSpace.xl.w, vertical: AppSpace.xs.h),
      child: Directionality(
        textDirection: ui.TextDirection.ltr,
        child: TrimViewer(
          trimmer: _trimmer,
          viewerHeight: 50.0,
          viewerWidth: MediaQuery.of(context).size.width - 40.w,
          maxVideoLength: _maxVideo,
          type: ViewerType.fixed,
          durationStyle: DurationStyle.FORMAT_MM_SS,
          editorProperties: TrimEditorProperties(
            borderPaintColor: AppRole.fixedAccent,
            borderWidth: 4,
            borderRadius: 5,
            circlePaintColor: AppRole.fixedAccent,
          ),
          areaProperties: TrimAreaProperties.fixed(thumbnailQuality: 25),
          onChangeStart: (value) => _startMs = value,
          onChangeEnd: (value) => _endMs = value,
          onChangePlaybackState: (_) {},
        ),
      ),
    );
  }

  Widget _captionBar() {
    return Padding(
      padding: EdgeInsets.fromLTRB(AppSpace.md.w, AppSpace.sm.h, AppSpace.md.w, AppSpace.md.h),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.end,
        children: [
          Expanded(
            child: AppTextField.styled(
              ChatStrings.addCaption.tr(),
              controller: _caption,
              keyboardType: TextInputType.multiline,
              textInputAction: TextInputAction.newline,
              minLines: 1,
              maxLines: 4,
              isTappedOutside: false,
              inputFormatters: [LengthLimitingTextInputFormatter(ChatsConstants.maxMessageLength)],
              fillColor: ColorManager.surfaceCardColor,
              textColor: ColorManager.textPrimary,
              cursorColor: AppRole.accentText,
              enabledBorder: OutlineInputBorder(borderRadius: 24.radius, borderSide: BorderSide.none),
              focusedBorder: OutlineInputBorder(borderRadius: 24.radius, borderSide: BorderSide.none),
              contentPadding: EdgeInsets.symmetric(horizontal: AppSpace.lg.w, vertical: AppSpace.sm.h),
            ),
          ),
          AppSpace.sm.wBox,
          GestureDetector(
            key: const ValueKey('preview_send'),
            onTap: _send,
            child: Container(
              padding: EdgeInsets.all(AppSpace.md.w),
              decoration: BoxDecoration(color: AppRole.accent, shape: BoxShape.circle),
              child: _busy
                  ? SizedBox(width: AppSize.iconSm.w, height: AppSize.iconSm.w, child: const AppLoading.inline())
                  : Icon(Icons.send_rounded, size: 20.w, color: AppRole.onAccent),
            ),
          ),
        ],
      ),
    );
  }
}
