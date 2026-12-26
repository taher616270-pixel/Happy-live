import 'package:general/src/features/room/engine/agora_config.dart';
import 'package:general/src/features/room/engine/agora_room_controller.dart';
import 'package:general/src/features/room/room_mode_meta.dart';
import 'package:general/src/features/room/room_panel.dart';
import 'package:general/src/features/room/room_assets.dart';
import 'package:general/src/features/room/room_strings.dart';
import 'package:general/src/features/room/room_constants.dart';
import 'package:general/src/features/room/room_colors.dart';
import 'dart:async';
import 'dart:io';

import 'package:general/src/core/cache/asset_cache_base.dart';
import 'package:general/src/core/cache/image_cache_manager.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/api.dart';
import 'package:general/src/features/room/room.dart';

/// الأوضاع اللي المنتقي يعرضها: المفتوح من اللوحة، وبس.
///
/// الفلترة هنا هي الحاجز الوحيد الحقيقي: ضغطة الوضع بتروح لـ`setupSeats`
/// وبتنزل على محرّك البث مباشرة من غير ما تعدّي على الباك‌إند، فالسيرفر مش
/// قادر يرفضها.
///
/// **الوضع المقفول ما يظهرش حتى لو الغرفة شغالة عليه** — وضع
/// اتقفل من اللوحة يختفي من المنتقي فورًا. الغرفة نفسها ما بتتحوّلش ولا حد
/// بينزل من المايك: هي تكمل على وضعها لحد ما حد جوّاها يختار من المنتقي أو
/// تفضى. والمنتقي في الحالة دي بيفتح والمختار فيه هو الافتراضي
/// ([effectiveModeId])، مش وضع مش موجود في القائمة.
List<UTDRoomMode> visibleRoomModes(List<UTDRoomMode> modes) {
  return modes.where((m) => RoomPanel.isModeEnabled(m.id)).toList();
}

/// الوضع اللي المنتقي يعلّمه كمختار.
///
/// وضع الغرفة الحالي لو لسه مفتوح؛ وإلا (الغرفة شغالة على وضع اتقفل) بنرجع
/// لأول افتراضي متاح: `3` ثم `0` — التخطيطان الأساسيان اللي اللوحة ما بتقفلهمش
/// — ثم أول عنصر ظاهر. ولو مفيش أي حاجة ظاهرة نرجّع الحالي: مافيش وش تاني
/// نعلّمه، والقائمة أصلًا فاضية فمافيش كارت هيتعلّم.
///
/// دي **قراءة فقط**: بتقول إيه المعلّم في القائمة، وما بتحوّلش الغرفة.
String effectiveModeId(List<UTDRoomMode> visible, String currentModeId) {
  if (RoomPanel.isModeEnabled(currentModeId)) return currentModeId;
  for (final fallbackId in const ['3', '0']) {
    for (final mode in visible) {
      if (mode.id == fallbackId) return mode.id;
    }
  }
  if (visible.isNotEmpty) return visible.first.id;
  return currentModeId;
}

class ChooseModeRoom extends StatelessWidget {
  final String roomId;
  final String modeRoom;
  // The cinema and the PK are presented here as extra "modes": each addon draws its own card through the room's mode-card place.
  const ChooseModeRoom({
    required this.modeRoom,
    required this.roomId,
    super.key,
  });

  @override
  Widget build(BuildContext context) {
    final controller = RoomData.instance.utdController;
    final agoraActive =
        AgoraConfig.isConfigured && AgoraRoomController.instance.isActive;
    if (controller == null && !agoraActive) return const SizedBox.shrink();

    // An admin (not the owner) changes only a scene mode: the seat layouts and the addons' cards are the owner's.
    final owner = RoomSession.instance.roomOrNull?.ownerId?.toString() == MyDataModel.getInstance().id?.toString();
    final allModes = !owner
        ? const <UTDRoomMode>[]
        : visibleRoomModes(
            (agoraActive
                    ? RoomScreenState.buildRoomModes()
                    : controller!.registeredModes)
                .where((m) => roomModeCardSlot.entryFor(m.id) == null)
                .toList(),
          );
    final selectedId = effectiveModeId(allModes, modeRoom);

    return Container(
      padding: context.paddingSymmetric(horizontal: 12),
      decoration: BoxDecoration(
        color: ColorManager.black.withValues(alpha: 0.8),
      ),
      child: SizedBox(
        height: MediaQuery.sizeOf(context).height / 1.8,
        child: Column(
          children: [
            Container(
              height: 46.h,
              width: double.maxFinite,
              decoration: BoxDecoration(
                borderRadius: BorderRadius.only(
                  topLeft: 10.radiusCircular,
                  topRight: 10.radiusCircular,
                ),
                color: ColorManager.transparent,
              ),
              child: Center(
                child: Text(
                  RoomStrings.choosePreferableMicMode.tr(),
                  style: context.bodyMedium
                      .size(13)
                      .w500
                      .colorExt(PinnedColors.textPrimary),
                ),
              ),
            ),
            Expanded(
              child: SingleChildScrollView(
                physics: const BouncingScrollPhysics(),
                child: Wrap(
                  spacing: 8.w,
                  runSpacing: 8.h,
                  alignment: WrapAlignment.center,
                  children: [
                    ...allModes.map((mode) {
                      final isSelected = selectedId == mode.id;
                      return RoomModeCard(
                        mode: mode,
                        isSelected: isSelected,
                        onTap: () {
                          // a seat layout picked while a scene mode runs ends it
                          final running = runningSceneMode(roomId);
                          if (running != null) _quietly(running.mode.stop(roomId));
                          // The engine changes the layout; the room keeps it for its next session once that worked (RoomLayoutSave).
                          RoomLayoutSave.afterSetup(
                            agoraActive
                                ? () async {
                                    AgoraRoomController.instance.modeId.value =
                                        mode.id;
                                    return true;
                                  }()
                                : controller!.seatController.setupSeats(
                                    identity:
                                        MyDataModel.getInstance().id.toString(),
                                    seatCount: mode.seatCount,
                                    seatMode:
                                        controller.seatController.seatMode.value,
                                    modeId: mode.id,
                                  ),
                            modeId: mode.id,
                          );
                          Navigator.pop(context);
                        },
                      );
                    }),
                    // The modes a feature outside the room brings (room.scene.mode): picking one starts it, its card again stops it.
                    for (final mode in roomSceneModes.visible())
                      if (mode.available(roomId))
                        RoomSpecialModeCard(
                          key: ValueKey('sceneModeCard_${mode.id}'),
                          label: mode.name(),
                          icon: Icons.extension_rounded,
                          meta: (mode.image ?? '').isEmpty ? null : RoomModeMeta(id: mode.id, image: mode.image!),
                          isSelected: runningSceneMode(roomId)?.mode.id == mode.id,
                          onTap: () {
                            final running = runningSceneMode(roomId)?.mode.id == mode.id;
                            Navigator.pop(context);
                            final ctx = navKey.currentContext;
                            if (running) {
                              _quietly(mode.stop(roomId));
                            } else if (ctx != null) {
                              _quietly(mode.pick(ctx, roomId));
                            }
                          },
                        ),
                    // The cards addons put here (the cinema), after the seat layouts.
                    if (owner)
                    for (final entry in roomModeCardSlot.visible())
                      if (entry.builder(
                              context,
                              RoomModeCardContext(
                                  roomId: roomId, closeSheet: () => Navigator.pop(context)))
                          case final card?)
                        card,
                  ],
                ),
              ),
            ),
            SizedBox(height: AppSpace.lg.h),
          ],
        ),
      ),
    );
  }
}

/// A scene mode's start or stop runs on its own: a failure is reported, never thrown into the sheet that is already closed.
void _quietly(Future<Object?> work) {
  unawaited(work.then<void>((_) {}, onError: (Object error, StackTrace stack) {
    debugPrint('scene mode: $error');
    debugPrintStack(stackTrace: stack, maxFrames: 5);
  }));
}

/// كارت وضع واحد. الوش (صورة/اسم) بييجي من اللوحة لو المالك حطّه، وإلا الكراسي
/// المرسومة والاسم المترجم زي ما هما.
class RoomModeCard extends StatelessWidget {
  final UTDRoomMode mode;
  final bool isSelected;
  final VoidCallback onTap;

  const RoomModeCard({
    required this.mode,
    required this.isSelected,
    required this.onTap,
    super.key,
  });

  @override
  Widget build(BuildContext context) {
    final meta = RoomConstants.roomModeMetaFor(mode.id);
    final cardWidth = (MediaQuery.of(context).size.width - 24 - 32 - 24) / 2;
    return InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(AppRadius.md),
      child: Container(
        width: cardWidth,
        height: cardWidth * 1.2,
        decoration: BoxDecoration(
          borderRadius: 12.radius,
          color:
              isSelected
                  ? RoomColors.textForgetColor.withValues(alpha: 0.15)
                  : ColorManager.white.withValues(alpha: 0.06),
          border: Border.all(
            color:
                isSelected
                    ? RoomColors.textForgetColor
                    : ColorManager.white.withValues(alpha: 0.15),
            width: isSelected ? 1.5 : 0.5,
          ),
        ),
        child: Column(
          mainAxisAlignment: MainAxisAlignment.center,
          children: [
            Expanded(
              child: Padding(
                padding: EdgeInsets.all(AppSpace.xs.w),
                child: _ModePreview(
                  meta: meta,
                  fallback: _SeatGrid(rows: mode.rows),
                ),
              ),
            ),
            Padding(
              padding: EdgeInsets.only(bottom: AppSpace.xs.h),
              child: Text(
                // اسم المالك نص جاهز مش مفتاح ترجمة — `.tr()` عليه كانت
                // هترجّعه كما هو في الغالب وتترجمه بالغلط لو صادف مفتاح.
                meta != null && meta.hasName
                    ? meta.name
                    : (mode.displayName ?? mode.id).tr(),
                style: context.bodyMedium
                    .size(9)
                    .w500
                    .colorExt(
                      isSelected
                          ? ColorManager.white
                          : ColorManager.white.withValues(alpha: 0.6),
                    ),
                textAlign: TextAlign.center,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// A non-seat "mode" card (cinema / PK) shown alongside the seat-layout modes.
class RoomSpecialModeCard extends StatelessWidget {
  final String label;
  final IconData icon;
  final RoomModeMeta? meta;
  final bool isSelected;
  final VoidCallback onTap;

  const RoomSpecialModeCard({
    super.key,
    required this.label,
    required this.icon,
    required this.isSelected,
    required this.onTap,
    this.meta,
  });

  @override
  Widget build(BuildContext context) {
    final cardWidth = (MediaQuery.of(context).size.width - 24 - 32 - 24) / 2;
    final iconWidget = Icon(
      icon,
      color: ColorManager.white.withValues(alpha: 0.85),
      size: 34.h,
    );
    return InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(AppRadius.md),
      child: Container(
        width: cardWidth,
        height: cardWidth * 1.2,
        decoration: BoxDecoration(
          borderRadius: 12.radius,
          color:
              isSelected
                  ? RoomColors.textForgetColor.withValues(alpha: 0.15)
                  : ColorManager.white.withValues(alpha: 0.06),
          border: Border.all(
            color:
                isSelected
                    ? RoomColors.textForgetColor
                    : ColorManager.white.withValues(alpha: 0.15),
            width: isSelected ? 1.5 : 0.5,
          ),
        ),
        child: Column(
          mainAxisAlignment: MainAxisAlignment.center,
          children: [
            if (meta?.hasImage ?? false)
              Expanded(
                child: Padding(
                  padding: EdgeInsets.all(AppSpace.xs.w),
                  child: _ModePreview(
                    meta: meta,
                    fallback: Center(child: iconWidget),
                  ),
                ),
              )
            else ...[
              iconWidget,
              AppSpace.sm.hBox,
            ],
            Text(
              label,
              style: context.bodyMedium
                  .size(10)
                  .w500
                  .colorExt(
                    isSelected
                        ? ColorManager.white
                        : ColorManager.white.withValues(alpha: 0.7),
                  ),
              textAlign: TextAlign.center,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
            ),
          ],
        ),
      ),
    );
  }
}

/// الكاش اللي صور الأوضاع بتتقري منه: كاش صور التطبيق كله. متغيّر عشان التست
/// يحط مكانه كاش بيعدّ النداءات ويتحكم في التنزيل.
@visibleForTesting
AssetCacheBase Function() roomModeImageCache = AssetCacheManager.new;

/// وش الوضع: صورة اللوحة من الكاش، وإلا [fallback] (الكراسي المرسومة أو أيقونة
/// السينما).
class _ModePreview extends StatefulWidget {
  final RoomModeMeta? meta;
  final Widget fallback;

  const _ModePreview({required this.fallback, this.meta});

  @override
  State<_ModePreview> createState() => _ModePreviewState();
}

class _ModePreviewState extends State<_ModePreview> {
  /// الصورة على الديسك: جاهزة من أول فريم لو اتنزّلت قبل كده.
  File? _file;

  /// التنزيل الجاري لو الصورة مش على الديسك.
  Future<File?>? _download;

  String get _image => widget.meta?.image ?? '';

  @override
  void initState() {
    super.initState();
    _resolve();
  }

  @override
  void didUpdateWidget(covariant _ModePreview oldWidget) {
    super.didUpdateWidget(oldWidget);
    if ((oldWidget.meta?.image ?? '') != _image) _resolve();
  }

  // Image.network كان بيجيب الصورة من النت كل مرة المنتقي يتفتح. الكاش هنا هو
  // نفس كاش صور التطبيق كله (AssetCacheManager) — مفتاحه مسار الملف، واللوحة
  // بتدّي كل رفعة اسم ملف عشوائي جديد، فالصورة الجديدة مفتاح جديد بتتنزّل
  // لوحدها والقديمة بيشيلها سقف الحجم. الرابط الفاضي ما بيلمسش الكاش خالص.
  void _resolve() {
    _file = null;
    _download = null;
    final image = _image;
    if (image.isEmpty) return;
    final cache = roomModeImageCache();
    _file = cache.cachedFileSync(image);
    if (_file == null) _download = cache.getCachedAsset(image);
  }

  @override
  Widget build(BuildContext context) {
    // صورة بتفشل (لينك غلط، الجهاز أوفلاين، الملف اتمسح) لازم ترجع للوش
    // الأصلي — مربع فاضي في المنتقي يخلّي الوضع مش قابل للتمييز.
    final seats = widget.fallback;
    if (_image.isEmpty) return seats;
    final file = _file;
    if (file != null) return _fileImage(file, seats);
    return FutureBuilder<File?>(
      future: _download,
      builder: (context, snapshot) {
        if (snapshot.connectionState != ConnectionState.done) {
          return Center(
            child: SizedBox(
              width: 18.w,
              height: 18.w,
              child: AppLoading(color: ColorManager.white.withValues(alpha: 0.6)),
            ),
          );
        }
        final downloaded = snapshot.data;
        return downloaded == null ? seats : _fileImage(downloaded, seats);
      },
    );
  }

  Widget _fileImage(File file, Widget seats) {
    return Image.file(
      file,
      fit: BoxFit.contain,
      gaplessPlayback: true,
      errorBuilder: (_, __, ___) {
        // ملف بايظ على الديسك: نشيله عشان المرة الجاية تنزّله من جديد.
        roomModeImageCache().evict(_image);
        return seats;
      },
    );
  }
}

class _SeatGrid extends StatelessWidget {
  final List<List<int>> rows;

  const _SeatGrid({required this.rows});

  @override
  Widget build(BuildContext context) {
    // a mode of 8 seats in a row (Star 40) is wider than its card: the dots shrink to fit, and a mode that already fits is not touched
    return FittedBox(
      key: const ValueKey('modeSeatGrid'),
      fit: BoxFit.scaleDown,
      child: Column(
        key: const ValueKey('modeSeatRows'),
      mainAxisAlignment: MainAxisAlignment.center,
      children:
          rows.map((row) {
            return Padding(
              padding: EdgeInsets.symmetric(vertical: AppSpace.xs.h),
              child: Row(
                mainAxisAlignment: MainAxisAlignment.center,
                children:
                    row.map((_) {
                      return Padding(
                        padding: EdgeInsets.symmetric(horizontal: AppSpace.xs.w),
                        child: _dot(),
                      );
                    }).toList(),
              ),
            );
          }).toList(),
    ),
    );
  }

  Widget _dot() {
    return Container(
      width: 20.w,
      height: 20.h,
      decoration: BoxDecoration(
        shape: BoxShape.circle,
        color: ColorManager.white.withValues(alpha: 0.4),
      ),
      child: Center(
        child: Image.asset(
          RoomAssets.seat,
          width: 10.w,
          height: 10.h,
          color: ColorManager.white.withValues(alpha: 0.5),
        ),
      ),
    );
  }
}
