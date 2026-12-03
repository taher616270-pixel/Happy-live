import 'package:general/src/features/room/room_assets.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/room.dart';
import 'package:general/src/features/room/app_room_spec.dart';
import 'package:general/src/features/room/room_layout_looks.dart';

class VisitorAvatar extends StatelessWidget {
  final String image;
  final String userId;
  final String name;
  final double size;

  const VisitorAvatar({
    super.key,
    required this.image,
    required this.userId,
    required this.name,
    required this.size,
  });

  @override
  Widget build(BuildContext context) {
    return UserImage(
      key: ValueKey("cached_$userId}"),
      image: image,
      displayName: name,
      imageSize: size,
    );
  }
}

/// The people the card of the room named, shown while the room has not listed its own: the count and the faces the card sent.
class CardVisitorsSheet extends StatelessWidget {
  const CardVisitorsSheet({super.key, required this.count, required this.faces});

  final int count;
  final List<UTDParticipant> faces;

  @override
  Widget build(BuildContext context) {
    return Container(
      key: const ValueKey('card_visitors_sheet'),
      width: double.infinity,
      padding: EdgeInsets.all(AppSpace.lg.r),
      decoration: BoxDecoration(
        color: AppRole.surface,
        borderRadius: BorderRadius.vertical(top: Radius.circular(AppRadius.sheet.r)),
      ),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text('$count', style: context.bodyLarge),
          AppSpace.md.hBox,
          Wrap(
            spacing: AppSpace.sm.w,
            runSpacing: AppSpace.sm.w,
            children: [
              for (final f in faces) VisitorAvatar(image: f.attributes['avatar'] ?? '', userId: f.id, name: '', size: 44.w),
            ],
          ),
        ],
      ),
    );
  }
}

class NumberOfVisitor extends StatelessWidget {
  final MyDataModel myDataModel;
  final String ownerId;
  final List<UTDParticipant> vistors;
  final EnterRoomModel roomData;

  /// The count the room's card gave, drawn until the room's own list of people arrives (then null): [vistors] are then only the faces the card had.
  final int? cardCount;

  /// `null` ⇒ [roomLayoutSpec], the layout look chosen now.
  final AppRoomSpec? roomSpec;

  /// Fewest chairs the strip shows when visitors sit on chairs; the rest are
  /// empty chairs.
  static const int minChairSlots = 3;

  const NumberOfVisitor({
    required this.ownerId,
    required this.vistors,
    required this.myDataModel,
    required this.roomData,
    this.roomSpec,
    this.cardCount,
    super.key,
  });

  String _resolveAvatar(UTDParticipant visitor) {
    final attr = visitor.attributes['avatar'];
    if (attr != null && attr.isNotEmpty) return attr;
    // visitor.id is a realtime participant identity and may be empty or
    // non-numeric; int.parse would throw FormatException and crash the header.
    final id = int.tryParse(visitor.id);
    if (id == null) return '';
    return UsersCache().getUser(id)?.image ?? '';
  }

  @override
  Widget build(BuildContext context) {
    final visitorsCount = cardCount ?? vistors.length;

    final maxVisitors = 6;
    final maxBeforeBadge = 5;

    final displayCount = visitorsCount == maxVisitors
        ? maxVisitors
        : visitorsCount > maxVisitors
            ? maxBeforeBadge
            : visitorsCount;

    // From the card there are only as many faces as it sent.
    final shown = cardCount == null ? displayCount : (displayCount < vistors.length ? displayCount : vistors.length);

    final onChairs = (roomSpec ?? roomLayoutSpec()).visitorsOnChairs;

    VisitorAvatar avatarAt(int index, double size) => VisitorAvatar(
      image: _resolveAvatar(vistors[index]),
      userId: vistors[index].id,
      name: vistors[index].attributes['name'] ?? '',
      size: size,
    );

    final visitorWidgets =
        onChairs
            ? List.generate(
              shown < minChairSlots ? minChairSlots : shown,
              (index) => Padding(
                padding: context.paddingSymmetric(horizontal: 2.0),
                child: VisitorChair(
                  size: 27.5.h,
                  visitor:
                      index < shown
                          ? avatarAt(index, 27.5.h)
                          : null,
                ),
              ),
            )
            : List.generate(shown, (index) {
              return Padding(
                padding: context.paddingSymmetric(horizontal: 3.0),
                child: avatarAt(
                  index,
                  visitorsCount == 6
                      ? 29.0.h
                      : 30.0.h,
                ),
              );
            });

    return InkWell(
      onTap: () {
        if (cardCount != null) {
          // The room has not listed its people yet: what is known is only the card's faces (no ids to look up), so the sheet shows those, and
          // with no faces there is nothing to open.
          if (vistors.isEmpty) return;
          showAppBottomSheet(context, bare: true, child: CardVisitorsSheet(count: cardCount!, faces: vistors));
          return;
        }
        showAppBottomSheet(context, bare: true, child: VisitorsRoomScreen(
            roomData: roomData,
            visitorIds: [for (final v in vistors) v.id],
          ),
        );
      },
      child: Row(
        children: [
          if (visitorsCount > 7)
            Container(
              padding: context.paddingSymmetric(vertical: 5.0, horizontal: 6.0),
              decoration: BoxDecoration(
                color: PinnedColors.gold,
                borderRadius: 40.radius,
              ),
              child: Text(
                '+${visitorsCount - 6}',
                style: context.bodySmall.colorExt(ColorManager.white).size(12),
              ),
            ),
          SizedBox(
            height: 27.5.h,
            child: Row(
              mainAxisAlignment: MainAxisAlignment.end,
              children: visitorWidgets,
            ),
          ),
          if (visitorsCount <= 7)
            Text(
              visitorsCount.toString(),
              style: context.bodyLarge.colorExt(ColorManager.white),
            ),
        ],
      ),
    );
  }
}

/// One visitor slot in the chairs look: an empty chair in a soft circle, or,
/// once a [visitor] takes it, just their avatar over the whole slot (the chair
/// is no longer drawn, so nothing peeks out under the face).
class VisitorChair extends StatelessWidget {
  final double size;
  final Widget? visitor;

  const VisitorChair({super.key, required this.size, this.visitor});

  @override
  Widget build(BuildContext context) {
    final seated = visitor;
    if (seated == null) {
      return Container(
        width: size,
        height: size,
        alignment: Alignment.center,
        decoration: BoxDecoration(
          shape: BoxShape.circle,
          color: ColorManager.onDark.withValues(alpha: 0.08),
          border: Border.all(
            color: ColorManager.onDark.withValues(alpha: 0.35),
          ),
        ),
        child: Image.asset(
          RoomAssets.seat,
          width: size * 0.55,
          height: size * 0.55,
          color: ColorManager.onDark.withValues(alpha: 0.7),
        ),
      );
    }
    return SizedBox(width: size, height: size, child: Center(child: seated));
  }
}
