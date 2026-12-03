import 'package:flutter/material.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/chats/chat_strings.dart';
import 'package:general/src/features/messages/presentation/messages/view/jump_plan.dart';

class ReplyJumpScope extends InheritedWidget {
  const ReplyJumpScope({super.key, required this.onJump, required super.child});

  final ValueChanged<int> onJump;

  static ValueChanged<int>? of(BuildContext context) =>
      context.getInheritedWidgetOfExactType<ReplyJumpScope>()?.onJump;

  @override
  bool updateShouldNotify(ReplyJumpScope oldWidget) => false;
}

class ConversationJump extends ChangeNotifier {
  ConversationJump({
    required this.controller,
    required this.indexOf,
    required this.loadOlder,
    required this.reachedTop,
  });

  final ScrollController controller;
  final int Function(int messageId) indexOf;
  final void Function() loadOlder;
  final bool Function() reachedTop;
  final ValueNotifier<int?> highlighted = ValueNotifier<int?>(null);

  GlobalKey? _key;
  int? _target;
  int? _builtLo;
  int? _builtHi;
  bool _running = false;
  bool _disposed = false;

  Key? keyFor(int? messageId) => messageId != null && messageId == _target ? _key : null;

  void built(int index) {
    if (_builtLo == null || index < _builtLo!) _builtLo = index;
    if (_builtHi == null || index > _builtHi!) _builtHi = index;
  }

  Future<bool> to(int messageId) async {
    if (_running || _disposed) return false;
    _running = true;
    highlighted.value = null;
    _target = messageId;
    _key = GlobalKey();
    _builtLo = null;
    _builtHi = null;
    notifyListeners();
    try {
      var moves = 0;
      var loads = 0;
      while (!_disposed) {
        await WidgetsBinding.instance.endOfFrame;
        final ctx = _key?.currentContext;
        if (ctx != null && ctx.mounted) {
          await Scrollable.ensureVisible(ctx, duration: const Duration(milliseconds: 300), alignment: 0.5);
          if (_disposed) return false;
          highlighted.value = messageId;
          Future.delayed(const Duration(milliseconds: 1200), () {
            if (!_disposed && highlighted.value == messageId) highlighted.value = null;
          });
          return true;
        }
        final index = indexOf(messageId);
        if (index < 0) {
          if (reachedTop() || ++loads > JumpPlan.attemptsLimit) return false;
          loadOlder();
          await Future<void>.delayed(const Duration(milliseconds: 150));
          continue;
        }
        if (!controller.hasClients) return false;
        final p = controller.position;
        final step = JumpPlan.next(
          index: index,
          attempt: ++moves,
          pixels: p.pixels,
          viewport: p.viewportDimension,
          min: p.minScrollExtent,
          max: p.maxScrollExtent,
          builtLo: _builtLo,
          builtHi: _builtHi,
        );
        if (step.stopped || step.failed) return false;
        _builtLo = null;
        _builtHi = null;
        controller.jumpTo(step.offset!);
      }
      return false;
    } finally {
      _running = false;
    }
  }

  @override
  void dispose() {
    _disposed = true;
    highlighted.dispose();
    super.dispose();
  }
}

class JumpHighlight extends StatelessWidget {
  const JumpHighlight({super.key, required this.jump, required this.messageId, required this.child});

  final ConversationJump jump;
  final int? messageId;
  final Widget child;

  @override
  Widget build(BuildContext context) {
    return ValueListenableBuilder<int?>(
      valueListenable: jump.highlighted,
      child: child,
      builder: (context, id, child) {
        final on = id != null && id == messageId;
        return AnimatedContainer(
          duration: Duration(milliseconds: on ? 150 : 2500),
          color: on ? AppRole.accent.withValues(alpha: 0.35) : AppRole.accent.withValues(alpha: 0),
          child: child,
        );
      },
    );
  }
}

Future<void> jumpToReplyOrTell(BuildContext context, ConversationJump jump, int messageId) async {
  final found = await jump.to(messageId);
  if (!found && context.mounted) AppToast.warning(context, ChatStrings.messageNotFound.tr());
}
