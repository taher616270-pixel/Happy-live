import 'dart:async';

import 'package:flutter/scheduler.dart';

import 'package:general/src/core/index.dart';

/// The notice over the open app (a message, a request): a card at the top with a round picture (the first letters of
/// the name when there is none), the title (who sent it, or the group) and a line or two. Not the error toast: it has no
/// tone, it wears the palette.
///
/// Only one card is ever on screen. A notice that arrives while one is showing replaces its text and adds to a small
/// "+N" count, so a burst of messages is one card, not a stack. A tap opens the latest, a swipe up (or sideways) closes.
/// [title], [body] and [imageUrl] arrive already translated / absolute; the kit knows no feature.
class AppNotice {
  AppNotice._();

  static void show(
    BuildContext? context, {
    required String title,
    String body = '',
    String imageUrl = '',
    VoidCallback? onTap,
  }) {
    if (context == null || !context.mounted) return;
    final cleanTitle = title.trim();
    final cleanBody = body.trim();
    if (cleanTitle.isEmpty && cleanBody.isEmpty) return;
    final overlay = Navigator.maybeOf(context)?.overlay;
    if (overlay == null) return;
    final notice = _Notice(
      title: cleanTitle.isEmpty ? cleanBody : cleanTitle,
      body: cleanTitle.isEmpty ? '' : cleanBody,
      imageUrl: imageUrl.trim(),
      onTap: onTap,
    );
    final phase = SchedulerBinding.instance.schedulerPhase;
    if (phase == SchedulerPhase.persistentCallbacks || phase == SchedulerPhase.midFrameMicrotasks) {
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (overlay.mounted) _controller.add(overlay, notice);
      });
    } else {
      _controller.add(overlay, notice);
    }
  }

  /// Removes the card, so one test's notice never reaches the next.
  @visibleForTesting
  static void resetForTest() => _controller.reset();

  static final _NoticeController _controller = _NoticeController();
}

class _Notice {
  const _Notice({required this.title, required this.body, required this.imageUrl, this.onTap});

  final String title;
  final String body;
  final String imageUrl;
  final VoidCallback? onTap;
}

/// What the one card shows: the latest notice and how many came after the first.
class _NoticeView {
  const _NoticeView(this.notice, this.more);

  final _Notice notice;
  final int more;
}

class _NoticeController {
  static const int _maxCount = 99;

  OverlayEntry? _entry;
  ValueNotifier<_NoticeView>? _view;

  void add(OverlayState overlay, _Notice notice) {
    final view = _view;
    if (_entry != null && view != null) {
      final more = view.value.more < _maxCount ? view.value.more + 1 : _maxCount;
      view.value = _NoticeView(notice, more);
      return;
    }
    final fresh = ValueNotifier(_NoticeView(notice, 0));
    _view = fresh;
    late final OverlayEntry entry;
    entry = OverlayEntry(builder: (_) => _NoticeCard(view: fresh, onDone: () => _finished(entry)));
    _entry = entry;
    try {
      overlay.insert(entry);
    } catch (_) {
      reset();
    }
  }

  void _finished(OverlayEntry entry) {
    if (!identical(_entry, entry)) return;
    try {
      entry.remove();
    } catch (swallowedError, swallowedStack) { logSwallowed(swallowedError, swallowedStack, '_NoticeController._finished'); }
    _entry = null;
    _view = null;
  }

  void reset() {
    try {
      _entry?.remove();
    } catch (swallowedError, swallowedStack) { logSwallowed(swallowedError, swallowedStack, '_NoticeController.reset'); }
    _entry = null;
    _view = null;
  }
}

class _NoticeCard extends StatefulWidget {
  const _NoticeCard({required this.view, required this.onDone});

  final ValueNotifier<_NoticeView> view;
  final VoidCallback onDone;

  @override
  State<_NoticeCard> createState() => _NoticeCardState();
}

class _NoticeCardState extends State<_NoticeCard> with SingleTickerProviderStateMixin {
  static const Duration _stay = Duration(seconds: 4);
  late final AnimationController _in = AnimationController(vsync: this, duration: const Duration(milliseconds: 200));
  Timer? _timer;
  bool _closing = false;
  double _drag = 0;

  @override
  void initState() {
    super.initState();
    _in.forward();
    widget.view.addListener(_onNewer);
    _arm();
  }

  void _arm() {
    _timer?.cancel();
    _timer = Timer(_stay, close);
  }

  void _onNewer() {
    if (_closing || !mounted) return;
    setState(() => _drag = 0);
    _arm();
  }

  Future<void> close() async {
    if (_closing || !mounted) return;
    _closing = true;
    _timer?.cancel();
    final reduce = MediaQuery.maybeOf(context)?.disableAnimations ?? false;
    if (!reduce) {
      _in.duration = const Duration(milliseconds: 150);
      await _in.reverse();
    }
    widget.onDone();
  }

  @override
  void dispose() {
    widget.view.removeListener(_onNewer);
    _timer?.cancel();
    _in.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final mq = MediaQuery.of(context);
    final wide = mq.size.width >= 600;
    final scaler = mq.textScaler.clamp(maxScaleFactor: 1.3);
    final radius = BorderRadius.circular(AppRadius.lg.r);
    final n = widget.view.value.notice;
    final more = widget.view.value.more;

    final card = Container(
      key: const ValueKey('app_notice_card'),
      constraints: BoxConstraints(minHeight: 64.h, maxWidth: wide ? 380 : 420),
      padding: EdgeInsetsDirectional.fromSTEB(AppSpace.md.w, AppSpace.md.h, AppSpace.lg.w, AppSpace.md.h),
      decoration: BoxDecoration(
        color: AppRole.surface,
        borderRadius: radius,
        border: Border.all(color: AppRole.border),
        boxShadow: ColorManager.palette.isDark
            ? const []
            : [BoxShadow(color: AppRole.shadow(0.10), blurRadius: 16, offset: const Offset(0, 6))],
      ),
      child: Row(
        children: [
          UserImage(
            key: ValueKey('app_notice_image_${n.imageUrl}|${n.title}'),
            imageSize: AppSize.avatarMd.w,
            borderRadius: BorderRadius.circular(AppRadius.full),
            boxFit: BoxFit.cover,
            displayName: n.title,
            image: n.imageUrl,
          ),
          AppSpace.md.wBox,
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              mainAxisSize: MainAxisSize.min,
              children: [
                Text(
                  n.title,
                  key: const ValueKey('app_notice_title'),
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: context.bodyMedium.w700.colorExt(AppRole.textPrimary),
                ),
                if (n.body.isNotEmpty)
                  Text(
                    n.body,
                    key: const ValueKey('app_notice_body'),
                    maxLines: 2,
                    overflow: TextOverflow.ellipsis,
                    style: context.bodyMedium.colorExt(AppRole.textPrimary.withValues(alpha: 0.78)),
                  ),
              ],
            ),
          ),
          if (more > 0) ...[
            AppSpace.sm.wBox,
            Container(
              key: const ValueKey('app_notice_count'),
              padding: EdgeInsetsDirectional.symmetric(horizontal: AppSpace.sm.w, vertical: AppSpace.xs.h),
              decoration: BoxDecoration(color: AppRole.accent, borderRadius: BorderRadius.circular(AppRadius.full)),
              child: Text(
                '+$more',
                style: context.bodyMedium.w700.colorExt(AppRole.onAccent),
              ),
            ),
          ],
        ],
      ),
    );

    final animated = FadeTransition(
      opacity: _in,
      child: AnimatedBuilder(
        animation: _in,
        builder: (_, child) => Transform.translate(offset: Offset(0, -16 * (1 - _in.value) + _drag), child: child),
        child: card,
      ),
    );

    final body = Listener(
      onPointerDown: (_) => _timer?.cancel(),
      onPointerUp: (_) {
        if (!_closing) _arm();
      },
      child: GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTap: () {
          final tap = widget.view.value.notice.onTap;
          close();
          tap?.call();
        },
        onVerticalDragUpdate: (d) => setState(() => _drag = (_drag + d.delta.dy).clamp(-120.0, 0.0)),
        onVerticalDragEnd: (_) {
          if (_drag <= -40) {
            close();
          } else {
            setState(() => _drag = 0);
          }
        },
        onHorizontalDragEnd: (d) {
          if ((d.primaryVelocity ?? 0).abs() > 300) close();
        },
        child: animated,
      ),
    );

    return MediaQuery(
      data: mq.copyWith(textScaler: scaler),
      child: Positioned(
        top: mq.padding.top + (wide ? 24 : 8),
        left: wide ? null : AppSpace.lg.w,
        right: wide ? 24 : AppSpace.lg.w,
        child: Align(
          alignment: wide ? AlignmentDirectional.topEnd : Alignment.topCenter,
          child: Semantics(
            liveRegion: true,
            container: true,
            label: [n.title, if (n.body.isNotEmpty) n.body].join('. '),
            child: Material(color: ColorManager.transparent, child: body),
          ),
        ),
      ),
    );
  }
}
