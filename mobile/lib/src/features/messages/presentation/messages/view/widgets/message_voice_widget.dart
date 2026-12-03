part of 'package:general/src/features/messages/presentation/messages/view/messages_page.dart';

class _MessageVoiceWidget extends StatelessWidget {
  const _MessageVoiceWidget({
    required this.entity,
    required this.params,
    this.next,
  });

  final MessagesEntity entity;
  final MessagesParameter params;

  /// The voice note right after this one in the conversation, started by itself when this one ends.
  final VoiceRef? next;

  @override
  Widget build(BuildContext context) {
    final bool isLocal = entity.albums?.isLocal ?? false;
    return _MessageShell(
      entity: entity,
      params: params,
      child: _VoiceBody(
        url:
            isLocal
                ? entity.albums?.file ?? ''
                : EndPoints.getImage(entity.albums?.file),
        isMe: Methods.isMe('${entity.userId}'),
        isLocal: isLocal,
        seconds: int.tryParse(entity.albums?.duration ?? ''),
        next: next,
        senderAvatar: params.image,
        senderName: params.name,
      ),
    );
  }
}

/// The player of a voice note: the kit's [AppVoicePlayer] fed by the controller of the note.
class _VoiceBody extends StatefulWidget {
  const _VoiceBody({
    required this.url,
    required this.isMe,
    this.isLocal = false,
    this.seconds,
    this.next,
    this.senderAvatar = '',
    this.senderName = '',
  });

  final String url;
  final bool isLocal, isMe;
  final int? seconds;
  final VoiceRef? next;

  /// The picture and the name of who sent it, drawn with the small microphone on a note that is not mine (mine has no picture).
  final String senderAvatar, senderName;

  @override
  State<_VoiceBody> createState() => _VoiceBodyState();
}

class _VoiceBodyState extends State<_VoiceBody> {
  late VoiceController _controller;
  late String _key;

  @override
  void initState() {
    _key = widget.url;
    _controller = VoicePlayerManager().voiceCtrl(
      widget.url,
      widget.isLocal,
      seconds: widget.seconds,
      next: widget.next,
    );
    if (!widget.isLocal) VoicePlaybackSource.instance.warm(widget.url);
    super.initState();
  }

  @override
  void didUpdateWidget(covariant _VoiceBody oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.next?.url != widget.next?.url)
      VoicePlayerManager().chainTo(_key, widget.next);
    final uploaded = oldWidget.isLocal && !widget.isLocal;
    if (oldWidget.url != widget.url && !uploaded) {
      VoicePlayerManager().disposeCtrl(_key);
      _key = widget.url;
      _controller = VoicePlayerManager().voiceCtrl(
        widget.url,
        widget.isLocal,
        seconds: widget.seconds,
        next: widget.next,
      );
      if (!widget.isLocal) VoicePlaybackSource.instance.warm(widget.url);
      setState(() {});
    }
  }

  @override
  void dispose() {
    VoicePlayerManager().disposeCtrl(_key);
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final c = _controller;
    return ValueListenableBuilder<double>(
      valueListenable: VoicePlaybackPrefs.speed,
      builder:
          (context, speed, _) => ValueListenableBuilder(
            valueListenable: c.updater,
            builder:
                (context, _, __) => AppVoicePlayer(
                    mine: widget.isMe,
                    playing: c.isPlaying,
                    loading: c.isDownloading,
                    failed: c.isDownloadError,
                    onRetry: () => c.play(),
                    position: c.currentDuration,
                    duration: c.maxDuration,
                    onToggle: () => c.isPlaying ? c.pausePlaying() : c.play(),
                    onSeek: c.onSeek,
                    speed: speed,
                    onSpeedChange: VoicePlayerManager().changeSpeed,
                    avatar: widget.isMe ? null : widget.senderAvatar,
                    avatarName: widget.senderName,
                    seed: widget.url.hashCode,
                    playLabel: ChatStrings.playVoice.tr(),
                    pauseLabel: ChatStrings.pauseVoice.tr(),
                    retryLabel: ChatStrings.retryDownload.tr(),
                  ),
          ),
    );
  }
}

class VoicePlayerManager {
  static final VoicePlayerManager _instance = VoicePlayerManager._internal();

  factory VoicePlayerManager() => _instance;

  VoicePlayerManager._internal();

  final Map<String, VoiceController> _controllers = {};

  /// The voice note that starts by itself when the one at the key ends.
  final Map<String, VoiceRef> _next = {};

  void chainTo(String url, VoiceRef? next) {
    if (next == null) {
      _next.remove(url);
    } else {
      _next[url] = next;
    }
  }

  /// Every note speeds up in turn 1, 1.5, 2 and the choice stays for every conversation.
  void changeSpeed(double to) {
    VoicePlaybackPrefs.setSpeed(to);
    for (final c in _controllers.values) {
      c.setPlaybackSpeed(to);
    }
  }

  /// A test replaces the starting of the next note (a real one needs the audio plugin).
  @visibleForTesting
  void Function(VoiceRef next)? onAutoplay;

  /// The note that ended at [url] hands over to the one right after it, if there is one.
  @visibleForTesting
  void playNextAfter(String url) {
    final n = _next[url];
    if (n == null) return;
    final hook = onAutoplay;
    if (hook != null) {
      hook(n);
      return;
    }
    final c = _controller(n.url, n.isLocal, seconds: n.seconds);
    c.play().catchError((_) {});
  }

  VoiceController voiceCtrl(
    String url,
    bool isFile, {
    int? seconds,
    VoiceRef? next,
  }) {
    chainTo(url, next);
    return _controller(url, isFile, seconds: seconds);
  }

  VoiceController _controller(String url, bool isFile, {int? seconds}) {
    if (_controllers.containsKey(url)) {
      return _controllers[url]!;
    }

    final controller = VoiceController(
      audioSrc: url,
      isFile: isFile,
      sourceResolver: VoicePlaybackSource.instance.resolve,
      maxDuration: Duration(
        seconds:
            seconds != null && seconds > 0 ? seconds : kMaxVoiceDurationSeconds,
      ),
      onComplete: () => playNextAfter(url),
      onPause: () {},
      onPlaying: () async {
        for (var entry in _controllers.entries) {
          if (entry.key != url && entry.value.isPlaying) {
            await entry.value.stopPlaying();
          }
        }
      },
    );

    controller.setPlaybackSpeed(VoicePlaybackPrefs.speed.value);
    _controllers[url] = controller;

    return controller;
  }

  Future<void> disposeCtrl(String url) async {
    if (_controllers.containsKey(url)) {
      final controller = _controllers[url];
      if (controller != null) {
        if (controller.isInit || controller.isPlaying) {
          await controller.stopPlaying();
        }
        await controller.dispose();
      }
      _controllers.remove(url);
    }
    _next.remove(url);
  }

  Future<void> disposeAll() async {
    for (var controller in _controllers.values) {
      await controller.stopPlaying();
      await controller.dispose();
    }
    _controllers.clear();
  }
}
