import 'dart:async';
import 'dart:html' as html;
import 'dart:ui_web' as ui_web;
import 'package:flutter/material.dart';

/// Opens Penalty Nations inside Happy Live and transfers only its short-lived game token.
Future<void> showPenaltyNationsGame(BuildContext context, {required Future<String> sessionToken}) {
  return showModalBottomSheet<void>(
    context: context,
    isScrollControlled: true,
    useSafeArea: true,
    isDismissible: true,
    enableDrag: true,
    backgroundColor: Colors.transparent,
    barrierColor: Colors.black54,
    builder: (sheetContext) => SizedBox(
      height: MediaQuery.of(sheetContext).size.height * .92,
      child: ClipRRect(
        borderRadius: const BorderRadius.vertical(top: Radius.circular(24)),
        child: _PenaltyNationsScreen(sessionFuture: sessionToken),
      ),
    ),
  );
}

class _PenaltyNationsScreen extends StatefulWidget {
  const _PenaltyNationsScreen({required this.sessionFuture});
  final Future<String> sessionFuture;
  @override
  State<_PenaltyNationsScreen> createState() => _PenaltyNationsScreenState();
}

class _PenaltyNationsScreenState extends State<_PenaltyNationsScreen> {
  String? _token;
  String? _error;
  late final String _viewType;
  html.IFrameElement? _frame;
  Timer? _retry;
  StreamSubscription<html.MessageEvent>? _messages;
  bool _delivered = false;

  void _deliver() {
    final frame = _frame;
    final token = _token;
    if (_delivered || frame == null || token == null || token.isEmpty) return;
    frame.contentWindow?.postMessage(
      {'type': 'happy-live-game-session', 'sessionToken': token},
      html.window.location.origin,
    );
  }

  @override
  void initState() {
    super.initState();
    _viewType = 'happy-live-penalty-nations-${DateTime.now().microsecondsSinceEpoch}';
    ui_web.platformViewRegistry.registerViewFactory(_viewType, (int id) {
      final frame = html.IFrameElement()
        ..title = 'Penalty Nations Cup'
        ..style.border = '0'
        ..style.width = '100%'
        ..style.height = '100%'
        ..style.display = 'block';
      _frame = frame;
      frame.setAttribute('allow', 'autoplay; fullscreen');
      frame.setAttribute('referrerpolicy', 'same-origin');
      frame.onLoad.listen((_) {
        _delivered = false;
        _retry?.cancel();
        _deliver();
        _retry = Timer.periodic(const Duration(milliseconds: 400), (_) => _deliver());
      });
      frame.src = '/games/penalty-nations/index.html';
      return frame;
    });
    _messages = html.window.onMessage.listen((event) {
      if (event.origin != html.window.location.origin || event.data is! Map) return;
      if (event.data['type'] == 'happy-live-game-session-received') {
        _delivered = true;
        _retry?.cancel();
        _retry = null;
      } else if (event.data['type'] == 'happy-live-game-session-failed') {
        _retry?.cancel();
        _retry = null;
        if (mounted) setState(() => _error = (event.data['message'] ?? 'تعذر تهيئة اللعبة').toString());
      } else if (event.data['type'] == 'happy-live-game-session-retry') {
        _delivered = false;
        _deliver();
      }
    });
    widget.sessionFuture.then((token) {
      if (!mounted) return;
      if (token.isEmpty) {
        setState(() => _error = 'جلسة اللعبة غير صالحة');
        return;
      }
      setState(() => _token = token);
      _deliver();
    }).catchError((_) {
      if (mounted) setState(() => _error = 'تعذر إنشاء جلسة اللعبة');
    });
  }

  @override
  void dispose() {
    _retry?.cancel();
    _messages?.cancel();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    if (_error != null) {
      return ColoredBox(color: const Color(0xFF0D0C13), child: Center(child: Text(_error!, style: const TextStyle(color: Colors.white))));
    }
    return ColoredBox(
      color: const Color(0xFF09080D),
      child: Stack(fit: StackFit.expand, children: [
        HtmlElementView(viewType: _viewType),
        if (_token == null)
          const ColoredBox(
            color: Color(0xFF0D0C13),
            child: Center(child: CircularProgressIndicator(valueColor: AlwaysStoppedAnimation<Color>(Color(0xFFE9C46A)))),
          ),
        Positioned(top: 8, left: 8, child: Material(
          color: Colors.black.withValues(alpha: .72),
          borderRadius: BorderRadius.circular(22),
          child: IconButton(onPressed: () => Navigator.of(context).pop(), icon: const Icon(Icons.close, color: Color(0xFFE9C46A)), tooltip: 'إغلاق اللعبة'),
        )),
      ]),
    );
  }
}
