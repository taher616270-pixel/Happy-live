import 'dart:async';
import 'dart:html' as html;
import 'dart:ui_web' as ui_web;
import 'package:flutter/material.dart';

/// Opens Chicken Road in an instant, responsive bottom sheet identical to Food Wheel.
/// The modal sheet slides up immediately without freezing or waiting for the network,
/// providing an ultra-fast and lightweight in-app experience.
Future<void> showChickenRoadGame(BuildContext context, {required Future<String> sessionToken}) {
  return showModalBottomSheet<void>(
    context: context,
    isScrollControlled: true,
    useSafeArea: true,
    isDismissible: true,
    enableDrag: true,
    backgroundColor: Colors.transparent,
    barrierColor: Colors.black54,
    builder: (sheetContext) => SizedBox(
      height: MediaQuery.of(sheetContext).size.height * 0.92,
      child: ClipRRect(
        borderRadius: const BorderRadius.vertical(top: Radius.circular(24)),
        child: _ChickenRoadScreen(sessionFuture: sessionToken),
      ),
    ),
  );
}

class _ChickenRoadScreen extends StatefulWidget {
  const _ChickenRoadScreen({required this.sessionFuture});
  final Future<String> sessionFuture;

  @override
  State<_ChickenRoadScreen> createState() => _ChickenRoadScreenState();
}

class _ChickenRoadScreenState extends State<_ChickenRoadScreen> {
  String? _token;
  String? _errorMessage;
  late final String _viewType;
  html.IFrameElement? _frame;
  Timer? _sessionDeliveryTimer;
  StreamSubscription<html.MessageEvent>? _messageSubscription;
  bool _sessionDelivered = false;

  void _deliverSession() {
    final frame = _frame;
    final token = _token;
    if (_sessionDelivered || frame == null || token == null || token.isEmpty) return;
    frame.contentWindow?.postMessage(
      {'type': 'happy-live-game-session', 'sessionToken': token},
      html.window.location.origin,
    );
  }

  @override
  void initState() {
    super.initState();
    _viewType = 'happy-live-chicken-road-${DateTime.now().microsecondsSinceEpoch}';
    ui_web.platformViewRegistry.registerViewFactory(_viewType, (int id) {
      final frame = html.IFrameElement()
        ..title = 'Chicken Road'
        ..style.border = '0'
        ..style.width = '100%'
        ..style.height = '100%'
        ..style.display = 'block';
      _frame = frame;
      frame.setAttribute('allow', 'autoplay');
      frame.setAttribute('referrerpolicy', 'same-origin');
      frame.onLoad.listen((_) {
        _sessionDelivered = false;
        _sessionDeliveryTimer?.cancel();
        _deliverSession();
        _sessionDeliveryTimer = Timer.periodic(
          const Duration(milliseconds: 400),
          (_) => _deliverSession(),
        );
      });
      frame.src = '/games/chicken-road/client/index.html';
      return frame;
    });

    _messageSubscription = html.window.onMessage.listen((event) {
      if (event.origin != html.window.location.origin ||
          event.data is! Map ||
          event.data['type'] != 'happy-live-game-session-received') return;
      _sessionDelivered = true;
      _sessionDeliveryTimer?.cancel();
      _sessionDeliveryTimer = null;
    });

    widget.sessionFuture.then((token) {
      if (!mounted) return;
      if (token.isEmpty) {
        setState(() => _errorMessage = 'جلسة اللعبة غير صالحة');
        return;
      }
      setState(() {
        _token = token;
      });
      _deliverSession();
    }).catchError((err) {
      if (!mounted) return;
      setState(() => _errorMessage = 'تعذر الاتصال بالخادم');
    });
  }

  @override
  void dispose() {
    _sessionDeliveryTimer?.cancel();
    _messageSubscription?.cancel();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    if (_errorMessage != null) {
      return Container(
        color: const Color(0xFF0D0C13),
        padding: const EdgeInsets.all(24),
        child: Column(
          mainAxisAlignment: MainAxisAlignment.center,
          children: [
            const Icon(Icons.error_outline_rounded, color: Color(0xFFFF5252), size: 48),
            const SizedBox(height: 16),
            Text(
              _errorMessage!,
              style: const TextStyle(color: Colors.white, fontSize: 16, fontWeight: FontWeight.bold),
              textAlign: TextAlign.center,
            ),
            const SizedBox(height: 20),
            ElevatedButton(
              style: ElevatedButton.styleFrom(
                backgroundColor: const Color(0xFFE9C46A),
                foregroundColor: const Color(0xFF14102E),
                shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14)),
              ),
              onPressed: () => Navigator.of(context).pop(),
              child: const Text('إغلاق', style: TextStyle(fontWeight: FontWeight.bold)),
            ),
          ],
        ),
      );
    }

    return ColoredBox(
      color: const Color(0xFF09080D),
      child: Stack(
        fit: StackFit.expand,
        children: [
          HtmlElementView(viewType: _viewType),
          if (_token == null)
            Container(
              color: const Color(0xFF0D0C13),
              child: const Center(
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    SizedBox(
                      width: 44,
                      height: 44,
                      child: CircularProgressIndicator(
                        strokeWidth: 3,
                        valueColor: AlwaysStoppedAnimation<Color>(Color(0xFFE9C46A)),
                      ),
                    ),
                    SizedBox(height: 18),
                    Text(
                      'جاري فتح جلسة Chicken Road...',
                      style: TextStyle(
                        color: Color(0xFFE9C46A),
                        fontSize: 15,
                        fontWeight: FontWeight.bold,
                      ),
                    ),
                  ],
                ),
              ),
            ),
          Positioned(
            top: 8,
            left: 8,
            child: Material(
              color: Colors.black.withValues(alpha: 0.72),
              borderRadius: BorderRadius.circular(22),
              child: IconButton(
                onPressed: () => Navigator.of(context).pop(),
                icon: const Icon(Icons.close, color: Color(0xFFE9C46A)),
                tooltip: 'إغلاق اللعبة',
              ),
            ),
          ),
        ],
      ),
    );
  }
}
