import 'package:general/src/core/index.dart';
import 'package:general/src/features/chats/chat_strings.dart';

/// Where "unread messages" starts in a conversation, decided once when the conversation opens: the reader's last read sequence at that moment. It does not move while the conversation stays open, so the line stays where the unread began until the reader leaves.
class UnreadMarker {
  const UnreadMarker({required this.index, required this.count});

  /// The list index (newest first) of the oldest unread message; the line is drawn above it.
  final int index;

  /// The unread messages from other people.
  final int count;

  /// [seqs] and [mine] are the conversation newest first. A null [readSeq] means the conversation had nothing unread when it opened. A message without a server sequence is still sending, so it is mine and never unread.
  static UnreadMarker? find({required int? readSeq, required List<int?> seqs, required List<bool> mine}) {
    if (readSeq == null) return null;
    int? oldest;
    var count = 0;
    for (var i = 0; i < seqs.length; i++) {
      final seq = seqs[i];
      if (seq == null || seq <= readSeq || mine[i]) continue;
      oldest = i;
      count++;
    }
    return oldest == null ? null : UnreadMarker(index: oldest, count: count);
  }
}

class UnreadDivider extends StatelessWidget {
  const UnreadDivider({super.key, required this.count});

  final int count;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: double.infinity,
      margin: context.paddingSymmetric(vertical: 8),
      padding: context.paddingSymmetric(vertical: 6, horizontal: 12),
      color: AppRole.accent.withValues(alpha: 0.12),
      alignment: Alignment.center,
      child: TextWidget(
        ChatStrings.unreadMessagesDivider.tr(namedArgs: {'count': '$count'}),
        isTranslate: false,
        style: context.bodySmall.colorExt(AppRole.textSecondary),
      ),
    );
  }
}

/// Brings the line to the reader once, when the conversation opens. The list builds only what is near the screen, so a far line has no context yet: scroll toward the older messages until it is built, then show it near the top.
class UnreadScroller {
  UnreadScroller({this.maxSteps = 40});

  final int maxSteps;
  final GlobalKey key = GlobalKey();
  bool _done = false;
  bool _running = false;

  bool get done => _done;

  Future<void> reach(ScrollController controller, {required bool Function() alive}) async {
    if (_done || _running) return;
    _running = true;
    try {
      for (var step = 0; step < maxSteps && alive(); step++) {
        await WidgetsBinding.instance.endOfFrame;
        if (!alive() || !controller.hasClients) return;
        final ctx = key.currentContext;
        if (ctx != null && ctx.mounted) {
          await Scrollable.ensureVisible(ctx, alignment: 0.85);
          _done = true;
          return;
        }
        final p = controller.position;
        if (p.pixels >= p.maxScrollExtent && step > 0) return;
        controller.jumpTo((p.pixels + p.viewportDimension * 0.9).clamp(p.minScrollExtent, p.maxScrollExtent));
      }
    } finally {
      _running = false;
    }
  }
}
