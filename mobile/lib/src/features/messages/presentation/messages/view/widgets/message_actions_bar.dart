part of 'package:general/src/features/messages/presentation/messages/view/messages_page.dart';

class MessageAction {
  const MessageAction({required this.icon, required this.label, required this.onTap, this.danger = false});

  final IconData icon;
  final String label;
  final VoidCallback onTap;
  final bool danger;
}

/// The bar a long press on a message brings up, the same in the one-to-one chat, a group and a channel: the reactions on top, the
/// actions (reply, copy, delete...) under them. It lives in the overlay without a barrier, so the first tap on an action does
/// its work at once; a tap anywhere else closes it and goes on to what it hit.
class MessageActionsBar {
  MessageActionsBar._();

  static OverlayEntry? _entry;
  static VoidCallback? _closed;
  static final GlobalKey _boxKey = GlobalKey(debugLabel: 'message_actions_bar');

  static bool get isShown => _entry != null;

  static Animation<double>? _leaving;
  static Animation<double>? _covered;

  static void _onLeaving(AnimationStatus status) {
    if (status == AnimationStatus.reverse || status == AnimationStatus.dismissed) hide();
  }

  static void _onCovered(AnimationStatus status) {
    if (status == AnimationStatus.forward || status == AnimationStatus.completed) hide();
  }

  static void show(
    BuildContext context, {
    required Offset position,
    required List<MessageAction> actions,
    ValueChanged<Emotions>? onReact,
    Emotions? picked,
    VoidCallback? onClosed,
  }) {
    hide();
    final overlay = Overlay.of(context, rootOverlay: true);
    final media = MediaQuery.of(context);
    final width = math.min(media.size.width - 2 * AppSpace.lg.w, 340.w);
    final left = (position.dx - width / 2).clamp(AppSpace.lg.w, media.size.width - width - AppSpace.lg.w).toDouble();
    final above = position.dy > media.padding.top + 150.h;
    final entry = OverlayEntry(
      builder: (_) => Positioned(
        left: left,
        top: above ? null : position.dy + AppSpace.md.h,
        bottom: above ? media.size.height - position.dy + AppSpace.md.h : null,
        width: width,
        child: _ActionsBox(
          key: _boxKey,
          actions: actions,
          onReact: onReact,
          picked: picked,
          close: hide,
        ),
      ),
    );
    _entry = entry;
    _closed = onClosed;
    overlay.insert(entry);
    GestureBinding.instance.pointerRouter.addGlobalRoute(_watchPointer);
    final route = ModalRoute.of(context);
    _leaving = route?.animation?..addStatusListener(_onLeaving);
    _covered = route?.secondaryAnimation?..addStatusListener(_onCovered);
  }

  static void hide() {
    final entry = _entry;
    if (entry == null) return;
    _entry = null;
    GestureBinding.instance.pointerRouter.removeGlobalRoute(_watchPointer);
    _leaving?.removeStatusListener(_onLeaving);
    _covered?.removeStatusListener(_onCovered);
    _leaving = null;
    _covered = null;
    entry.remove();
    final closed = _closed;
    _closed = null;
    closed?.call();
  }

  static void _watchPointer(PointerEvent event) {
    if (event is! PointerDownEvent) return;
    final box = _boxKey.currentContext?.findRenderObject();
    if (box is RenderBox && box.attached) {
      final rect = box.localToGlobal(Offset.zero) & box.size;
      if (rect.contains(event.position)) return;
    }
    hide();
  }
}

class _ActionsBox extends StatelessWidget {
  const _ActionsBox({super.key, required this.actions, required this.onReact, required this.picked, required this.close});

  final List<MessageAction> actions;
  final ValueChanged<Emotions>? onReact;
  final Emotions? picked;
  final VoidCallback close;

  @override
  Widget build(BuildContext context) {
    return Material(
      color: AppRole.surface,
      elevation: 8,
      borderRadius: BorderRadius.circular(AppRadius.lg.r),
      child: Padding(
        padding: EdgeInsets.all(AppSpace.sm.w),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            if (onReact != null)
              Row(
                mainAxisAlignment: MainAxisAlignment.spaceEvenly,
                children: [
                  for (final emotion in Emotions.values)
                    InkResponse(
                      key: ValueKey('react_${emotion.name}'),
                      onTap: () {
                        onReact!(emotion);
                        close();
                      },
                      child: Opacity(
                        opacity: picked == null || picked == emotion ? 1 : 0.5,
                        child: Image.asset(emotion.assetImage, width: 30.w, height: 30.w),
                      ),
                    ),
                ],
              ),
            if (onReact != null && actions.isNotEmpty) SizedBox(height: AppSpace.sm.h),
            Row(
              mainAxisAlignment: MainAxisAlignment.spaceEvenly,
              children: [
                for (final action in actions)
                  Expanded(
                    child: InkWell(
                      key: ValueKey('action_${action.label}'),
                      borderRadius: BorderRadius.circular(AppRadius.md.r),
                      onTap: () {
                        close();
                        action.onTap();
                      },
                      child: Padding(
                        padding: EdgeInsets.symmetric(vertical: AppSpace.sm.h),
                        child: Column(
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            AppIcon(action.icon, tone: action.danger ? AppIconTone.danger : AppIconTone.primary),
                            SizedBox(height: AppSpace.xs.h),
                            Text(
                              action.label,
                              maxLines: 2,
                              textAlign: TextAlign.center,
                              overflow: TextOverflow.ellipsis,
                              style: context.bodySmall.colorExt(action.danger ? AppRole.dangerText : AppRole.textPrimary),
                            ),
                          ],
                        ),
                      ),
                    ),
                  ),
              ],
            ),
          ],
        ),
      ),
    );
  }
}
