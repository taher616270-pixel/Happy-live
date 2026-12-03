import 'package:general/src/core/index.dart';

/// One choice of the attach menu: an icon and its name. The caller decides what [onTap] does.
class AppAttachItem {
  const AppAttachItem({required this.icon, required this.label, required this.onTap, this.keyName});

  final IconData icon;
  final String label;
  final VoidCallback onTap;

  /// Suffix of the item's key (`attach_item_<keyName>`), for tests and screen readers.
  final String? keyName;
}

/// The attach panel of a write box, WhatsApp style: it opens right above [child] (the paperclip), aligned to its start edge in
/// both reading directions, one row per item with the icon and its name, over a light dim of the page. A tap outside, on the
/// paperclip again, or on an item closes it. [items] come from the caller; a null or empty list leaves [child] alone.
class AppAttachAnchor extends StatefulWidget {
  const AppAttachAnchor({super.key, required this.items, required this.builder});

  final List<AppAttachItem>? items;

  /// Builds the paperclip; call `toggle` from its tap.
  final Widget Function(BuildContext context, VoidCallback toggle) builder;

  @override
  State<AppAttachAnchor> createState() => AppAttachAnchorState();
}

class AppAttachAnchorState extends State<AppAttachAnchor> {
  final LayerLink _link = LayerLink();
  OverlayEntry? _entry;

  bool get isOpen => _entry != null;

  void toggle() => isOpen ? close() : _open();

  void close() {
    _entry?.remove();
    _entry = null;
    if (mounted) setState(() {});
  }

  void _open() {
    final items = widget.items;
    if (items == null || items.isEmpty) return;
    final TextDirection dir = Directionality.of(context);
    _entry = OverlayEntry(
      builder: (_) => Directionality(
        textDirection: dir,
        child: Stack(
          children: [
            Positioned.fill(
              child: GestureDetector(
                key: const ValueKey('attach_scrim'),
                behavior: HitTestBehavior.opaque,
                onTap: close,
                child: ColoredBox(color: AppRole.shadow(0.25)),
              ),
            ),
            CompositedTransformFollower(
              link: _link,
              showWhenUnlinked: false,
              targetAnchor: AlignmentDirectional.topStart.resolve(dir),
              followerAnchor: AlignmentDirectional.bottomStart.resolve(dir),
              offset: Offset(0, -AppSpace.sm.h),
              child: _Panel(
                items: items,
                onPick: (i) {
                  close();
                  i.onTap();
                },
              ),
            ),
          ],
        ),
      ),
    );
    Overlay.of(context).insert(_entry!);
    setState(() {});
  }

  @override
  void didUpdateWidget(AppAttachAnchor oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (isOpen && (widget.items == null || widget.items!.isEmpty)) close();
  }

  @override
  void dispose() {
    _entry?.remove();
    _entry = null;
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => CompositedTransformTarget(link: _link, child: widget.builder(context, toggle));
}

class _Panel extends StatelessWidget {
  const _Panel({required this.items, required this.onPick});

  final List<AppAttachItem> items;
  final ValueChanged<AppAttachItem> onPick;

  @override
  Widget build(BuildContext context) {
    return Material(
      key: const ValueKey('attach_panel'),
      color: AppRole.surface,
      elevation: 0,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(AppRadius.lg.r),
        side: BorderSide(color: AppRole.borderStrong),
      ),
      clipBehavior: Clip.antiAlias,
      child: ConstrainedBox(
        constraints: BoxConstraints(minWidth: 180.w, maxWidth: 260.w),
        child: IntrinsicWidth(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              for (final i in items)
                InkWell(
                  key: ValueKey('attach_item_${i.keyName ?? i.label}'),
                  onTap: () => onPick(i),
                  child: Padding(
                    padding: EdgeInsetsDirectional.symmetric(horizontal: AppSpace.lg.w, vertical: AppSpace.md.h),
                    child: Row(
                      children: [
                        Container(
                          width: AppSize.avatarSm.w * 0.9,
                          height: AppSize.avatarSm.w * 0.9,
                          decoration: BoxDecoration(shape: BoxShape.circle, color: AppRole.accent),
                          child: Icon(i.icon, size: AppSize.iconSm.sp, color: AppRole.onAccent),
                        ),
                        SizedBox(width: AppSpace.md.w),
                        Flexible(
                          child: Text(i.label, maxLines: 1, overflow: TextOverflow.ellipsis, style: context.bodyMedium.colorExt(AppRole.textPrimary)),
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
  }
}
