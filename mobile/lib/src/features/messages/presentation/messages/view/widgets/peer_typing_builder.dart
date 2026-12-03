import 'dart:async';

import 'package:flutter/widgets.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/chats/data/engine/realtime_client.dart';

/// Builds with `true` for a few seconds after the peer's `client-typing`, then with `false`.
class PeerTypingBuilder extends StatefulWidget {
  const PeerTypingBuilder({
    super.key,
    required this.peerUserId,
    required this.builder,
    this.showFor = const Duration(seconds: 4),
  });

  final int peerUserId;
  final Widget Function(BuildContext context, bool typing) builder;
  final Duration showFor;

  @override
  State<PeerTypingBuilder> createState() => _PeerTypingBuilderState();
}

class _PeerTypingBuilderState extends State<PeerTypingBuilder> {
  StreamSubscription<int>? _sub;
  Timer? _hide;
  bool _typing = false;

  @override
  void initState() {
    super.initState();
    if (di.isRegistered<RealtimeClient>()) {
      _sub = di<RealtimeClient>().typingOf(widget.peerUserId).listen((_) {
        _hide?.cancel();
        _hide = Timer(widget.showFor, () {
          if (mounted) setState(() => _typing = false);
        });
        if (!_typing && mounted) setState(() => _typing = true);
      });
    }
  }

  @override
  void dispose() {
    _sub?.cancel();
    _hide?.cancel();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => widget.builder(context, _typing);
}
