import 'dart:async';
import 'dart:math' as math;

import 'package:flutter/foundation.dart' show visibleForTesting;
import 'package:flutter/scheduler.dart';

import 'package:general/src/core/index.dart';

enum AppToastTone { success, danger, warning, info }

/// The one toast of the app. Top of the screen, a surface card with a tone
/// bar and icon (the message is always the ink colour, so contrast holds on
/// any palette). One toast is visible at a time; the rest wait in a queue of
/// three, the same tone+text within 2 s is dropped, and a higher priority tone
/// (danger > warning > info/success) replaces the visible one.
///
/// [message] arrives already translated (from the server, or a local fallback
/// for network failures) so it is never translated again.
class AppToast {
  AppToast._();

  static void show(
    BuildContext? context,
    String message, {
    AppToastTone tone = AppToastTone.info,
    String? title,
    bool? dismissible,
    bool loading = false,
    VoidCallback? onTap,
  }) {
    if (context == null || !context.mounted) return;
    final text = message.trim();
    if (text.isEmpty && !loading) return;
    final overlay = Navigator.maybeOf(context)?.overlay;
    if (overlay == null) return;
    final request = _ToastRequest(
      tone: tone,
      message: loading ? tr(StringManager.pleaseWait_) : text,
      title: title,
      dismissible:
          dismissible ??
          (tone == AppToastTone.danger || tone == AppToastTone.warning),
      loading: loading,
      onTap: onTap,
    );
    // Inserting an overlay entry mid-build/layout throws: defer to the end of
    // the frame instead.
    final phase = SchedulerBinding.instance.schedulerPhase;
    if (phase == SchedulerPhase.persistentCallbacks ||
        phase == SchedulerPhase.midFrameMicrotasks) {
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (overlay.mounted) _controller.add(overlay, request);
      });
    } else {
      _controller.add(overlay, request);
    }
  }

  /// A failed request as a danger toast, with the failure's own translated text. Nothing is shown for a cancelled
  /// request or a ban (the banned screen already says it), whose message is empty.
  static void failure(BuildContext? c, NetworkExceptions cause, {String? title}) =>
      show(c, cause.message, tone: AppToastTone.danger, title: title);

  static void success(BuildContext? c, String m, {String? title}) =>
      show(c, m, tone: AppToastTone.success, title: title);
  static void error(BuildContext? c, String m, {String? title}) =>
      show(c, m, tone: AppToastTone.danger, title: title);
  static void warning(BuildContext? c, String m, {String? title}) =>
      show(c, m, tone: AppToastTone.warning, title: title);
  static void info(BuildContext? c, String m, {String? title}) =>
      show(c, m, tone: AppToastTone.info, title: title);

  /// Takes the "please wait" toast away (the visible one, or one still queued) the moment what it
  /// waited for is on screen. Any other toast stays.
  static void dismissLoading() => _controller.dismissLoading();

  /// Empties the queue, the dedupe memory and the visible toast, so one test's toast never reaches the next.
  @visibleForTesting
  static void resetForTest() => _controller.reset();

  static final _ToastController _controller = _ToastController();
}

class _ToastRequest {
  _ToastRequest({
    required this.tone,
    required this.message,
    required this.title,
    required this.dismissible,
    required this.loading,
    this.onTap,
  });

  final VoidCallback? onTap;
  final AppToastTone tone;
  final String message;
  final String? title;
  final bool dismissible;
  final bool loading;

  int get priority => switch (tone) {
    AppToastTone.danger => 3,
    AppToastTone.warning => 2,
    _ => 1,
  };

  String get key => '${tone.name}|$message';

  /// Every toast goes away by itself after four seconds (two for a loading one).
  Duration get duration => Duration(seconds: loading ? 2 : 4);
}

class _ToastController {
  final List<_ToastRequest> _queue = [];
  final Map<String, DateTime> _recent = {};
  OverlayState? _overlay;
  OverlayEntry? _entry;
  _ToastRequest? _current;
  GlobalKey<_ToastCardState>? _cardKey;
  static const int _maxQueue = 3;

  void add(OverlayState overlay, _ToastRequest r) {
    _overlay = overlay;
    final now = DateTime.now();
    _recent.removeWhere(
      (_, t) => now.difference(t) > const Duration(seconds: 2),
    );
    if (_recent.containsKey(r.key)) {
      _cardKey?.currentState?.pulse();
      return;
    }
    _recent[r.key] = now;
    final cur = _current;
    if (cur == null) {
      _display(r);
      return;
    }
    if (r.priority > cur.priority) {
      _removeNow();
      _display(r);
      return;
    }
    _enqueue(r);
  }

  void _enqueue(_ToastRequest r) {
    _queue.add(r);
    while (_queue.length > _maxQueue) {
      _queue.removeAt(0);
    }
  }

  void _display(_ToastRequest r) {
    final overlay = _overlay;
    if (overlay == null || !overlay.mounted) {
      reset();
      return;
    }
    _current = r;
    final key = GlobalKey<_ToastCardState>();
    _cardKey = key;
    late final OverlayEntry entry;
    entry = OverlayEntry(
      builder:
          (_) =>
              _ToastCard(key: key, request: r, onDone: () => _finished(entry)),
    );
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
    } catch (swallowedError, swallowedStack) { logSwallowed(swallowedError, swallowedStack, '_ToastController._finished'); }
    _entry = null;
    _current = null;
    _cardKey = null;
    if (_queue.isNotEmpty) _display(_queue.removeAt(0));
  }

  void _removeNow() {
    try {
      _entry?.remove();
    } catch (swallowedError, swallowedStack) { logSwallowed(swallowedError, swallowedStack, '_ToastController._removeNow'); }
    _entry = null;
    _current = null;
    _cardKey = null;
  }

  void dismissLoading() {
    _queue.removeWhere((r) => r.loading);
    final cur = _current;
    if (cur == null || !cur.loading) return;
    // So the next "please wait" within two seconds is shown, not swallowed as a repeat.
    _recent.remove(cur.key);
    _cardKey?.currentState?.close();
  }

  void reset() {
    _removeNow();
    _queue.clear();
    _recent.clear();
    _overlay = null;
  }
}

class _ToastCard extends StatefulWidget {
  const _ToastCard({super.key, required this.request, required this.onDone});

  final _ToastRequest request;
  final VoidCallback onDone;

  @override
  State<_ToastCard> createState() => _ToastCardState();
}

class _ToastCardState extends State<_ToastCard> with TickerProviderStateMixin {
  late final AnimationController _in = AnimationController(
    vsync: this,
    duration: const Duration(milliseconds: 180),
  );
  late final AnimationController _pulse = AnimationController(
    vsync: this,
    duration: const Duration(milliseconds: 220),
  );
  Timer? _timer;
  bool _closing = false;
  double _drag = 0;

  @override
  void initState() {
    super.initState();
    _in.forward();
    _arm();
  }

  void _arm() {
    _timer?.cancel();
    _timer = Timer(widget.request.duration, close);
  }

  void pulse() {
    _pulse.forward(from: 0);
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
    _timer?.cancel();
    _in.dispose();
    _pulse.dispose();
    super.dispose();
  }

  Color _iconColor(bool dark) => switch (widget.request.tone) {
    AppToastTone.success => AppRole.successText,
    AppToastTone.danger => AppRole.dangerText,
    AppToastTone.warning => AppRole.warning,
    AppToastTone.info => AppRole.info,
  };

  IconData get _icon => switch (widget.request.tone) {
    AppToastTone.success => Icons.check_circle_rounded,
    AppToastTone.danger => Icons.error_rounded,
    AppToastTone.warning => Icons.warning_amber_rounded,
    AppToastTone.info => Icons.info_rounded,
  };

  Color get _barColor => switch (widget.request.tone) {
    AppToastTone.success => AppRole.success,
    AppToastTone.danger => AppRole.danger,
    AppToastTone.warning => AppRole.warning,
    AppToastTone.info => AppRole.info,
  };

  @override
  Widget build(BuildContext context) {
    final r = widget.request;
    final mq = MediaQuery.of(context);
    // The inset of the real window, not only the one the tree above passes down: a screen that removes the top padding from its own subtree (to
    // lay a picture under the status bar) would otherwise put the toast under the clock.
    final topInset = math.max(
      mq.padding.top,
      MediaQueryData.fromView(View.of(context)).padding.top,
    );
    // Where the overlay itself starts on the screen: a nested overlay that begins below the status bar must not add the inset a second time.
    final overlayBox = Overlay.maybeOf(context)?.context.findRenderObject();
    final overlayTop =
        overlayBox is RenderBox && overlayBox.attached && overlayBox.hasSize
            ? overlayBox.localToGlobal(Offset.zero).dy
            : 0.0;
    final wide = mq.size.width >= 600;
    final tone = _iconColor(ColorManager.palette.isDark);
    final scaler = mq.textScaler.clamp(maxScaleFactor: 1.3);
    final radius = BorderRadius.circular(AppRadius.lg.r);

    // The card is as tall as its text and no taller: 56 dp for one line, 72 for two (88 with a title), in dp and not scaled by the screen height.
    // The line count is measured with the width the text really gets (the card minus the bar, the padding, the icon and the close button).
    final cardWidth = math.min(
      wide ? 380.0 : 420.0,
      mq.size.width - (wide ? 48 : 2 * AppSpace.md.w),
    );
    final textWidth =
        cardWidth -
        4 -
        AppSpace.lg.w -
        32 -
        AppSpace.md -
        (r.dismissible ? AppSpace.md + 48 : 0) -
        AppSpace.sm.w;
    final measured = TextPainter(
      text: TextSpan(text: r.message, style: context.bodyMedium),
      textDirection: Directionality.of(context),
      textScaler: scaler,
      maxLines: 2,
    )..layout(maxWidth: math.max(textWidth, 1));
    final lines = measured.computeLineMetrics().length;
    measured.dispose();
    final height =
        (lines > 1 || r.title != null ? 72.0 : 56.0) +
        (r.title != null && lines > 1 ? 16 : 0);
    final card = Container(
      key: const ValueKey('app_toast_card'),
      constraints: BoxConstraints(
        minHeight: height,
        maxHeight: height,
        maxWidth: wide ? 380 : 420,
      ),
      decoration: BoxDecoration(
        color: AppRole.surface,
        borderRadius: radius,
        border: Border.all(color: AppRole.border),
        boxShadow:
            ColorManager.palette.isDark
                ? const []
                : [
                  BoxShadow(
                    color: AppRole.shadow(0.08),
                    blurRadius: 12,
                    offset: const Offset(0, 4),
                  ),
                ],
      ),
      child: ClipRRect(
        borderRadius: radius,
        child: IntrinsicHeight(
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Container(width: 4, color: _barColor),
              Expanded(
                child: Padding(
                  padding: EdgeInsetsDirectional.fromSTEB(
                    AppSpace.lg.w,
                    0,
                    AppSpace.sm.w,
                    0,
                  ),
                  child: Row(
                    children: [
                      Container(
                        width: 32,
                        height: 32,
                        decoration: BoxDecoration(
                          shape: BoxShape.circle,
                          color: _barColor.withValues(alpha: 0.14),
                        ),
                        child:
                            r.loading
                                ? Padding(
                                  padding: const EdgeInsets.all(7),
                                  child: CircularProgressIndicator(
                                    strokeWidth: 2,
                                    valueColor: AlwaysStoppedAnimation(tone),
                                  ),
                                )
                                : Icon(_icon, size: 20, color: tone),
                      ),
                      AppSpace.md.wBox,
                      Expanded(
                        child: Padding(
                          padding: EdgeInsets.symmetric(vertical: AppSpace.sm),
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            mainAxisSize: MainAxisSize.min,
                            children: [
                              if (r.title != null)
                                Text(
                                  r.title!,
                                  maxLines: 1,
                                  overflow: TextOverflow.ellipsis,
                                  style: context.bodyMedium.w600.colorExt(AppRole.textPrimary),
                                ),
                              Text(
                                r.message,
                                maxLines: 2,
                                overflow: TextOverflow.ellipsis,
                                textAlign: TextAlign.start,
                                style: context.bodyMedium.colorExt(AppRole.textPrimary),
                              ),
                            ],
                          ),
                        ),
                      ),
                      if (r.dismissible) AppSpace.md.wBox,
                      if (r.dismissible)
                        AppIconButton(
                          icon: Icons.close,
                          semanticLabel: tr(StringManager.close),
                          onPressed: close,
                        ),
                    ],
                  ),
                ),
              ),
            ],
          ),
        ),
      ),
    );

    final animated = FadeTransition(
      opacity: _in,
      child: AnimatedBuilder(
        animation: Listenable.merge([_in, _pulse]),
        builder:
            (_, child) => Transform.translate(
              offset: Offset(0, -12 * (1 - _in.value) + _drag),
              child: Transform.scale(
                scale: 1 + 0.02 * _pulse.value * (1 - _pulse.value) * 4,
                child: child,
              ),
            ),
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
        onTap:
            r.onTap == null
                ? null
                : () {
                  final tap = r.onTap!;
                  close();
                  tap();
                },
        onVerticalDragUpdate:
            (d) =>
                setState(() => _drag = (_drag + d.delta.dy).clamp(-120.0, 0.0)),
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
        top: math.max(0.0, topInset + (wide ? 24 : 8) - overlayTop),
        left: wide ? null : AppSpace.md.w,
        right: wide ? 24 : AppSpace.md.w,
        child: Align(
          alignment: wide ? AlignmentDirectional.topEnd : Alignment.topCenter,
          child: Semantics(
            liveRegion: true,
            container: true,
            label: [if (r.title != null) r.title!, r.message].join('. '),
            child: Material(color: ColorManager.transparent, child: body),
          ),
        ),
      ),
    );
  }
}
