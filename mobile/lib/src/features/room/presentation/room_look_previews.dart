import 'package:general/src/components/id_look/id_look_entity.dart';
import 'package:general/src/core/entities/my_data_entity.dart';
import 'package:flutter/widgets.dart';
import 'package:general/src/core/index.dart' show AppRadius, AppSpace, ColorManager, ImageViewWidget;
import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:general/src/features/room/engine/entrance_banner_view.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/model/my_data_model.dart';
import 'package:general/src/features/room/presentation/component/profile/profile_card_preview.dart';
import 'package:general/src/features/room/presentation/component/profile/profile_frame_preview.dart';

/// The place the store and the bag draw their previews from.
const String _lookPreviewPlace = 'mall.look_preview';

typedef _Build = Widget Function(BuildContext context, Map<String, Object?> item);

PlaceEntry _look(String kind, _Build build) =>
    PlaceEntry(id: kind, feature: 'voice_rooms', data: {'build': build});

/// What the store and the bag preview with the room's own drawing: the profile
/// card (a frame, a special ID) and the entrance banner, so the preview is what
/// others will see in the room. The ids are the kinds the place documents;
/// without the room it draws the plain media.
final List<PlaceEntry> roomLookPreviews = [
  _look(
    'profile_frame',
    (context, item) => ProfileCardPreview(
      frame: ProfileFramePreview.forItem(
        image: (item['svg'] as String?) ?? '',
        imageType: (item['type'] as String?) ?? '',
      ),
    ),
  ),
  _look(
    'special_id',
    (context, item) => ProfileCardPreview(
      idValue: (item['idValue'] as String?) ?? (item['name'] as String?) ?? '',
      idStyle: item['idStyle'] as ImageColorEntity?,
    ),
  ),
  _look('entrance', (context, item) {
    final width = ScreenUtil().screenWidth - 32.w;
    final height = width * 120 / 750;
    final me = MyDataModel.getInstance();
    final asset = switch ((item['type'] as String?) ?? '') {
      'svga' || 'zz' || 'pag' || 'mp4' => (item['svg'] as String?) ?? '',
      _ => (item['image'] as String?) ?? '',
    };
    return EntranceBannerView(
      url: asset,
      stillImage: item['image'] as String?,
      name: me.name ?? '',
      avatarUrl: me.profile?.image,
      width: width,
      height: height,
      loop: true,
    );
  }),
  // The scene kinds of the store: a backdrop with the room's own empty seats on it, and a seat shape (open and locked)
  // on a plain stage.
  _look('backdrop', (context, item) => _stage(backdrop: (item['image'] as String?) ?? '')),
  _look(
    'seat_shape',
    (context, item) => _stage(
      open: (item['image'] as String?) ?? '',
      locked: (item['svg'] as String?) ?? '',
      lockedCount: 2,
    ),
  ),
];

/// A room stage for the store: [backdrop] behind, eight seats on it. [open] and [locked] are the seat pictures
/// (empty means the plain white circle the room itself draws for an empty seat).
Widget _stage({String? backdrop, String open = '', String locked = '', int lockedCount = 0}) {
  Widget seat(String url) => AspectRatio(
        aspectRatio: 1,
        child: Padding(
          padding: EdgeInsets.all(AppSpace.xs.w),
          child: DecoratedBox(
            decoration: BoxDecoration(shape: BoxShape.circle, color: ColorManager.white.withValues(alpha: 0.4)),
            child: url.isEmpty
                ? const SizedBox.shrink()
                : ClipRRect(borderRadius: BorderRadius.circular(AppRadius.sm.r), child: ImageViewWidget(url: url, boxFit: BoxFit.cover, fallbackBuilder: (_) => const SizedBox.shrink())),
          ),
        ),
      );
  Widget row(int from) => Row(
        children: [
          for (var i = from; i < from + 4; i++) Expanded(child: seat(i >= 8 - lockedCount ? locked : open)),
        ],
      );
  return AspectRatio(
    aspectRatio: 3 / 4,
    child: ClipRRect(
      borderRadius: BorderRadius.circular(AppRadius.lg.r),
      child: Stack(
        fit: StackFit.expand,
        children: [
          ColoredBox(color: ColorManager.role.backdropBottom),
          if (backdrop != null && backdrop.isNotEmpty)
            ImageViewWidget(url: backdrop, boxFit: BoxFit.cover, fallbackBuilder: (_) => const SizedBox.shrink()),
          Align(
            alignment: const Alignment(0, -0.3),
            child: Padding(
              padding: EdgeInsets.symmetric(horizontal: AppSpace.sm.w),
              child: Column(mainAxisSize: MainAxisSize.min, children: [row(0), row(4)]),
            ),
          ),
        ],
      ),
    ),
  );
}

void registerRoomLookPreviews() {
  for (final entry in roomLookPreviews) {
    Places.register(_lookPreviewPlace, entry);
  }
}
