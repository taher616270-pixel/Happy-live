import 'dart:async';
import 'dart:io';
import 'dart:ui' show ImageFilter;

import 'package:general/src/core/index.dart';
import 'package:general/src/features/chats/chat_strings.dart';
import 'package:general/src/features/chats/common/media_auto_download_prefs.dart';
import 'package:general/src/features/chats/data/engine/chat_media_store.dart';

/// A received photo or video the way WhatsApp shows it: a faded preview with the size of the file and a download button until the
/// file is on the phone; the download ring with a cancel while it comes (by itself when the settings say so for this kind, or on the
/// tap); a retry when it failed; and, once it is on the phone, [builder] with that file - never downloaded again, nothing plays
/// while it comes down. The same piece serves the private chat, the group and the channel.
class MediaDownloadGate extends StatefulWidget {
  const MediaDownloadGate({
    super.key,
    required this.url,
    required this.kind,
    required this.width,
    required this.height,
    required this.builder,
    this.previewUrl,
    this.store,
  });

  final String url;
  final ChatMediaKind kind;
  final double width, height;

  /// A small picture of the file (the first frame), when the server gave one; the faded preview is plain without it.
  final String? previewUrl;
  final Widget Function(BuildContext context, File file) builder;
  final ChatMediaStore? store;

  @override
  State<MediaDownloadGate> createState() => _MediaDownloadGateState();
}

class _MediaDownloadGateState extends State<MediaDownloadGate> {
  ChatMediaStore get _store => widget.store ?? ChatMediaStore.instance;
  late bool _ready;

  @override
  void initState() {
    super.initState();
    _ready = _store.isReady;
    _prepare();
  }

  @override
  void didUpdateWidget(covariant MediaDownloadGate old) {
    super.didUpdateWidget(old);
    if (old.url != widget.url) _prepare();
  }

  Future<void> _prepare() async {
    await _store.ensureReady();
    if (!mounted) return;
    if (!_ready) setState(() => _ready = true);
    final state = _store.watch(widget.url).value;
    if (state.status != MediaDownloadStatus.idle) return;
    if (await MediaAutoDownloadPrefs.shouldAutoDownload(widget.kind)) {
      if (mounted) unawaited(_store.start(widget.url));
    }
  }

  @override
  Widget build(BuildContext context) {
    if (!_ready) return _frame(null);
    return ValueListenableBuilder<MediaDownloadState>(
      valueListenable: _store.watch(widget.url),
      builder: (context, state, _) {
        final file = state.file;
        if (state.status == MediaDownloadStatus.done && file != null) return widget.builder(context, file);
        return _frame(state);
      },
    );
  }

  Widget _frame(MediaDownloadState? state) {
    return SizedBox(
      width: widget.width,
      height: widget.height,
      child: Stack(
        fit: StackFit.expand,
        children: [
          ImageFiltered(
            imageFilter: ImageFilter.blur(sigmaX: 12, sigmaY: 12),
            child: (widget.previewUrl ?? '').isEmpty
                ? ColoredBox(key: const ValueKey('media_gate_plain_preview'), color: AppRole.surfaceSunken)
                : ImageViewWidget(
                    url: EndPoints.getImage(widget.previewUrl),
                    width: widget.width,
                    height: widget.height,
                    boxFit: BoxFit.cover,
                  ),
          ),
          if (state != null) Center(child: _control(context, state)),
        ],
      ),
    );
  }

  Widget _control(BuildContext context, MediaDownloadState state) {
    final side = (AppSize.avatarSm + AppSpace.sm).h;
    Widget disc(Widget child) => Container(
          width: side,
          height: side,
          decoration: BoxDecoration(color: AppRole.coverGlass, shape: BoxShape.circle),
          alignment: Alignment.center,
          child: child,
        );
    switch (state.status) {
      case MediaDownloadStatus.downloading:
        return Semantics(
          button: true,
          label: ChatStrings.cancelDownload.tr(),
          child: GestureDetector(
            key: const ValueKey('media_cancel'),
            behavior: HitTestBehavior.opaque,
            onTap: () => _store.cancel(widget.url),
            child: Stack(
              alignment: Alignment.center,
              children: [
                disc(Icon(Icons.close_rounded, color: AppRole.onCover, size: AppSize.icon.h)),
                AppProgress.circular(value: state.progress, size: side, color: AppRole.onCover),
              ],
            ),
          ),
        );
      case MediaDownloadStatus.failed:
        return Semantics(
          button: true,
          label: ChatStrings.retryDownload.tr(),
          child: GestureDetector(
            key: const ValueKey('media_retry'),
            behavior: HitTestBehavior.opaque,
            onTap: () => _store.start(widget.url),
            child: disc(Icon(Icons.refresh_rounded, color: AppRole.onCover, size: AppSize.icon.h)),
          ),
        );
      case MediaDownloadStatus.idle:
      case MediaDownloadStatus.done:
        return Semantics(
          button: true,
          label: ChatStrings.downloadMedia.tr(),
          child: GestureDetector(
            key: const ValueKey('media_download'),
            behavior: HitTestBehavior.opaque,
            onTap: () => _store.start(widget.url),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                disc(Icon(Icons.download_rounded, color: AppRole.onCover, size: AppSize.icon.h)),
                FutureBuilder<int?>(
                  future: _store.sizeOf(widget.url),
                  builder: (context, snap) {
                    final size = snap.data;
                    if (size == null) return const SizedBox.shrink();
                    return Padding(
                      padding: EdgeInsets.only(top: AppSpace.xs.h),
                      child: Text(
                        ChatMediaStore.sizeText(size),
                        key: const ValueKey('media_size'),
                        style: context.bodySmall.colorExt(AppRole.onCover),
                      ),
                    );
                  },
                ),
              ],
            ),
          ),
        );
    }
  }
}
