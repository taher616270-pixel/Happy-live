import 'package:general/src/core/index.dart';

/// One person in [AppStatusStrip]: the card of their status. [cover] fills the card (the picture, the first frame of a video, the colour and
/// words of a written one), [avatar] and [name] sit over its top, and [state] is the edge of the card.
class AppStatusItem {
  const AppStatusItem({this.cover, this.avatar, required this.name, this.personName, this.state = AppRingState.none, this.canAdd = false, this.quietCover = true, this.onTap, this.onAdd});

  /// Fills the card; give it a cover fit. Null (no status yet): the quiet sunken colour of the kit.
  final Widget? cover;

  /// The owner's picture at [AppStatusCard.avatarSize]; the card clips it to a circle. Null (no picture): the first letter of
  /// [personName] (or of [name]) on a disc, as [InitialsAvatar] draws it everywhere else.
  final Widget? avatar;
  final String name;

  /// Whose letter the disc shows when there is no picture; for "my status" the [name] is a label, so pass the person here.
  final String? personName;
  final AppRingState state;

  /// The card of my own status: the plus mark, the way to add one. With no [cover] the whole card is that plus.
  final bool canAdd;
  /// A watched status dims its [cover] under a veil. False when the cover quiets itself (a written status keeps its words at full ink).
  final bool quietCover;
  final VoidCallback? onTap;

  /// The plus mark alone (when I already have a status the card opens it and the mark adds another); null: the mark follows [onTap].
  final VoidCallback? onAdd;
}

/// A tall rounded card for a row of statuses, the same size and corners as a trending card: the status filling it under two fades (the name's fade only over a picture), the
/// owner's picture and name over its top. A new status has the thick accent edge, a watched one the thin grey edge and a quieter picture, none
/// the plain card; the edge is drawn inside the card so the row does not move between states.
class AppStatusCard extends StatelessWidget {
  const AppStatusCard({super.key, required this.item, this.ownerRing = false});

  final AppStatusItem item;

  /// The look of the status page: a taller card with no edge, the owner's picture in a ring (new: accent, watched: grey) over its start
  /// corner, and my own empty card a picture with the plus on it and the words under it. False: the card the moments use.
  final bool ownerRing;

  /// The card of [ownerRing] (the reference's 77x136, a little larger), kit units. The picture is 40 inside a ring of 48. Both sides scale with the
  /// screen's width (`.w`), so the 4:7 proportion holds on every screen (width by `.w` and height by `.h` made 78x131 on a phone).
  static const double ringWidth = 80;
  static const double ringHeight = 140;
  static const double ringAvatarSize = 40;

  /// Size in kit units (scaled with `.w` / `.h`): the trending card's.
  static const double width = 112;
  static const double height = 150;

  /// The owner's picture over the top of the card, kit units.
  static const double avatarSize = 28;

  @override
  Widget build(BuildContext context) {
    final radius = BorderRadius.circular((ownerRing ? AppSpace.md : AppRadius.md).r);
    final Color? edge = AppAvatarRing.colorOf(item.state);
    final double line = item.state == AppRingState.seen ? AppRing.seenStroke : AppRing.stroke;
    final bool empty = item.cover == null;
    final double mark = (ownerRing ? 18 : 26).w;
    final VoidCallback? addTap = item.onAdd ?? item.onTap;
    return Semantics(
      button: item.onTap != null,
      label: item.name,
      excludeSemantics: true,
      child: SizedBox(
        key: const ValueKey('status_item'),
        width: (ownerRing ? ringWidth : width).w,
        height: ownerRing ? ringHeight.w : height.h,
        child: ClipRRect(
          borderRadius: radius,
          child: Stack(
            fit: StackFit.expand,
            children: [
              ColoredBox(color: AppRole.surfaceSunken, child: item.cover),
              if (item.state == AppRingState.seen && !empty && !item.canAdd && item.quietCover) ColoredBox(key: const ValueKey('status_seen_veil'), color: AppRole.shadow(0.28)),
              if (!(ownerRing && empty))
              Positioned(
                left: 0,
                right: 0,
                top: 0,
                height: 56.h,
                child: DecoratedBox(
                  decoration: BoxDecoration(
                    gradient: LinearGradient(begin: Alignment.bottomCenter, end: Alignment.topCenter, colors: [ColorManager.transparent, AppRole.shadow(0.6)]),
                  ),
                ),
              ),
              if (!empty)
                Positioned(
                  left: 0,
                  right: 0,
                  bottom: 0,
                  height: 60.h,
                  child: DecoratedBox(
                    decoration: BoxDecoration(
                      gradient: LinearGradient(begin: Alignment.topCenter, end: Alignment.bottomCenter, colors: [ColorManager.transparent, AppRole.shadow(0.7)]),
                    ),
                  ),
                ),
              if (ownerRing && empty && item.canAdd)
                Center(
                  child: Padding(
                    padding: EdgeInsets.only(bottom: AppSpace.xl.h),
                    child: Stack(
                      clipBehavior: Clip.none,
                      children: [
                        ClipOval(
                          child: ColoredBox(
                            color: AppRole.accentSoft,
                            child: SizedBox(
                              width: (ringAvatarSize + AppSpace.sm).w,
                              height: (ringAvatarSize + AppSpace.sm).w,
                              child: item.avatar ?? InitialsAvatar(name: item.personName ?? item.name, size: (ringAvatarSize + AppSpace.sm).w),
                            ),
                          ),
                        ),
                        PositionedDirectional(
                          end: -2.w,
                          bottom: -2.w,
                          child: Container(
                            key: const ValueKey('status_add_mark'),
                            width: mark,
                            height: mark,
                            decoration: BoxDecoration(shape: BoxShape.circle, color: AppRole.accent, border: Border.all(color: AppRole.surface, width: 2.w)),
                            child: AppSvgIcon(AppSvg.plus, size: 16, color: AppRole.onAccent),
                          ),
                        ),
                      ],
                    ),
                  ),
                )
              else if (ownerRing)
                PositionedDirectional(
                  start: AppSpace.sm.w,
                  top: AppSpace.sm.h,
                  child: AppAvatarRing(
                    state: item.state,
                    slim: true,
                    child: SizedBox(
                      width: ringAvatarSize.w,
                      height: ringAvatarSize.w,
                      child: item.avatar ?? InitialsAvatar(name: item.personName ?? item.name, size: ringAvatarSize.w),
                    ),
                  ),
                )
              else
              PositionedDirectional(
                start: AppSpace.sm.w,
                end: AppSpace.sm.w,
                top: AppSpace.sm.h,
                child: Row(
                  children: [
                    ClipOval(
                      child: SizedBox(
                        width: avatarSize.w,
                        height: avatarSize.w,
                        child: item.avatar ?? InitialsAvatar(name: item.personName ?? item.name, size: avatarSize.w),
                      ),
                    ),
                  ],
                ),
              ),
              PositionedDirectional(
                start: AppSpace.sm.w,
                end: AppSpace.sm.w,
                bottom: AppSpace.sm.h,
                child: Row(
                  children: [
                    Expanded(
                      child: Text(item.name, maxLines: 2, overflow: TextOverflow.ellipsis, style: AppText.caption(context, color: empty ? AppRole.textPrimary : AppRole.onDark).w700),
                    ),
                  ],
                ),
              ),
              Positioned.fill(
                child: Material(
                  type: MaterialType.transparency,
                  child: InkWell(onTap: item.onTap),
                ),
              ),
              if (empty && item.canAdd && !ownerRing)
                Center(
                  child: Container(
                    key: const ValueKey('status_add_mark'),
                    width: mark,
                    height: mark,
                    decoration: BoxDecoration(shape: BoxShape.circle, color: AppRole.accent),
                    child: AppSvgIcon(AppSvg.plus, size: 16, color: AppRole.onAccent),
                  ),
                ),
              if (!empty && item.canAdd)
                PositionedDirectional(
                  end: AppSpace.sm.w,
                  top: AppSpace.sm.h,
                  child: GestureDetector(
                    behavior: HitTestBehavior.opaque,
                    onTap: addTap,
                    child: Container(
                      key: const ValueKey('status_add_mark'),
                      width: mark,
                      height: mark,
                      decoration: BoxDecoration(shape: BoxShape.circle, color: AppRole.accent, border: Border.all(color: AppRole.onDark, width: 1.5.w)),
                      child: AppSvgIcon(AppSvg.plus, size: 16, color: AppRole.onAccent),
                    ),
                  ),
                ),
              if (ownerRing && !(empty && item.canAdd))
                Positioned.fill(
                  child: IgnorePointer(
                    child: DecoratedBox(
                      key: const ValueKey('status_card_edge'),
                      decoration: BoxDecoration(borderRadius: radius, border: Border.all(color: AppRole.onDark.withValues(alpha: 0.12), width: 1.w)),
                    ),
                  ),
                ),
              if (edge != null && !ownerRing)
                Positioned.fill(
                  child: IgnorePointer(
                    child: DecoratedBox(
                      key: const ValueKey('status_edge'),
                      decoration: BoxDecoration(borderRadius: radius, border: Border.all(color: edge, width: line.w)),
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

/// A row of status cards that scrolls sideways under the search of the moments and at the top of the status tab. Built on [AppStatusCard] and
/// [AppHorizontalStrip]; the first card is usually "mine" ([AppStatusItem.canAdd]).
class AppStatusStrip extends StatelessWidget {
  const AppStatusStrip({super.key, required this.items, this.ownerRing = false});

  final List<AppStatusItem> items;

  /// See [AppStatusCard.ownerRing].
  final bool ownerRing;

  @override
  Widget build(BuildContext context) {
    return AppHorizontalStrip(
      height: ownerRing ? AppStatusCard.ringHeight : AppStatusCard.height,
      heightByWidth: ownerRing,
      itemCount: items.length,
      itemBuilder: (context, i) => AppStatusCard(item: items[i], ownerRing: ownerRing),
    );
  }
}
