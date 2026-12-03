import 'package:general/src/components/utd_stream/room_hive.dart' show RoomHive;
import 'package:general/src/components/word_filter/word_filter.dart';
import 'package:general/src/features/live/live_strings.dart';
import 'dart:io';

import 'package:general/src/core/index.dart';
import 'package:general/src/core/widgets/body_theme_background.dart';
import 'package:general/src/features/live/presentation/live_room_data.dart';
import 'package:general/src/features/live/engine/models/stream_model.dart';
import 'package:general/src/features/live/data/live_room_api.dart';

/// Host-only broadcast settings (إعدادات البث), opened from the live room's
/// (...) more-sheet: edit the broadcast NAME, the intro (المقدمة) and the
/// broadcast's own COVER image mid-stream. Saves through the same
/// `rooms/{owner}/edit` call the pre-live composer uses, updates the local
/// room model, and broadcasts `live_meta_updated` so every current viewer's
/// header/details refresh instantly.
class LiveBroadcastSettingsSheet {
  static Future<void> show(BuildContext context) {
    final room = LiveRoomData.instance.roomOrNull;
    if (room == null) return Future.value();
    return showAppBottomSheet<void>(
      context,
      bare: true,
      child: _BroadcastSettingsBody(room: room),
    );
  }
}

class _BroadcastSettingsBody extends StatefulWidget {
  final StreamModel room;
  const _BroadcastSettingsBody({required this.room});

  @override
  State<_BroadcastSettingsBody> createState() => _BroadcastSettingsBodyState();
}

class _BroadcastSettingsBodyState extends State<_BroadcastSettingsBody> {
  late final TextEditingController _name =
      TextEditingController(text: widget.room.title ?? '');
  late final TextEditingController _intro =
      TextEditingController(text: widget.room.intro ?? '');
  File? _pickedCover;
  bool _saving = false;
  final ImagePicker _picker = ImagePicker();

  @override
  void dispose() {
    _name.dispose();
    _intro.dispose();
    super.dispose();
  }

  Future<void> _pickCover() async {
    final file = await Methods.pickImageSafely(
      _picker,
      source: ImageSource.gallery,
      imageQuality: 85,
    );
    if (file == null || !mounted) return;
    setState(() => _pickedCover = File(file.path));
  }

  Future<void> _save() async {
    if (_saving) return;
    final room = widget.room;
    final name = _name.text.trim();
    final intro = _intro.text.trim();
    final nameChanged =
        name.isNotEmpty && name != (room.title ?? '').trim();
    final introChanged = intro != (room.intro ?? '').trim();
    if (!nameChanged && !introChanged && _pickedCover == null) {
      Navigator.pop(context);
      return;
    }
    if (nameChanged && !WordFilter.allows(name)) return;
    if (introChanged && !WordFilter.allows(intro)) return;
    setState(() => _saving = true);
    final result = await di<LiveRoomApi>().updateBroadcast(
      streamId: room.streamId.toString(),
      title: nameChanged ? name : null,
      intro: introChanged ? intro : null,
      cover: _pickedCover,
    );
    if (!mounted) return;
    result.fold(
      (failure) {
        setState(() => _saving = false);
        AppToast.error(context, NetworkExceptions.getErrorMessage(failure));
      },
      (success) {
        // The edit response carries the saved room (incl. the uploaded
        // cover's storage path) — apply it locally so the header/details
        // reflect the change without re-entering.
        final updated = success.data;
        final newCover = updated?.cover;
        room.copyWith(
          title: nameChanged ? name : null,
          intro: introChanged ? intro : null,
          cover:
              (newCover != null && newCover.isNotEmpty) ? newCover : null,
        );
        if (nameChanged) {
          // Keep the pre-live composer's prefill in sync with the rename.
          HiveManager().saveData(
              RoomHive.prefsBox, RoomHive.lastLiveTitleKey, name);
        }
        // Tell everyone currently watching (handled in the gift message
        // handler as `live_meta_updated`), and poke the local header rebuild.
        LiveRoomData.instance.sendLiveRoomData(data: {
          'message': 'live_meta_updated',
          'n': room.title ?? '',
          'i': room.intro ?? '',
          'c': room.cover ?? '',
        });
        LiveRoomData.instance.liveController?.refreshParticipants();
        AppToast.success(context, StringManager.success.tr());
        Navigator.pop(context);
      },
    );
  }

  Widget _coverThumb() {
    final saved = widget.room.cover ?? '';
    Widget child;
    if (_pickedCover != null) {
      child = Image.file(_pickedCover!,
          width: 64.r, height: 64.r, fit: BoxFit.cover);
    } else if (saved.isNotEmpty) {
      child = ImageViewWidget(
        url: EndPoints.getImage(saved),
        width: 64.r,
        height: 64.r,
        boxFit: BoxFit.cover,
        displayName: _name.text,
      );
    } else {
      child = Container(
        width: 64.r,
        height: 64.r,
        color: AppRole.textSecondary.withValues(alpha: 0.12),
        child: Icon(Icons.camera_alt,
            color: AppRole.textSecondary, size: 24.sp),
      );
    }
    return GestureDetector(
      onTap: _pickCover,
      child: Stack(
        clipBehavior: Clip.none,
        children: [
          ClipRRect(borderRadius: BorderRadius.circular(AppRadius.md.r), child: child),
          PositionedDirectional(
            bottom: -4,
            end: -4,
            child: Container(
              padding: EdgeInsets.all(AppSpace.xs.r),
              decoration: BoxDecoration(
                color: AppRole.accent,
                shape: BoxShape.circle,
                border: Border.all(color: AppRole.onDark, width: 1),
              ),
              child: Icon(Icons.edit, color: AppRole.onAccent, size: 11.sp),
            ),
          ),
        ],
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return Padding(
      // Keep the sheet above the keyboard while editing.
      padding:
          EdgeInsets.only(bottom: MediaQuery.viewInsetsOf(context).bottom),
      // Follows the app body theme (color/gradient/image) like the home, via the
      // clipped Stack pattern; text uses adaptive tokens so it stays readable.
      child: Container(
        clipBehavior: Clip.antiAlias,
        decoration: BoxDecoration(
          borderRadius: BorderRadius.vertical(top: Radius.circular(AppRadius.sheet.r)),
        ),
        child: Stack(
          children: [
            Positioned.fill(
              child: BodyThemeBackground(
                  fallbackColor: AppRole.surface)),
            Padding(
              padding: EdgeInsets.fromLTRB(AppSpace.xl.w, AppSpace.md.h, AppSpace.xl.w, AppSpace.xxl.h),
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Container(
                    width: 40,
                    height: 4,
                    decoration: BoxDecoration(
                      color: AppRole.textSecondary.withValues(alpha: 0.4),
                      borderRadius: BorderRadius.circular(AppRadius.full),
                    ),
                  ),
                  AppSpace.lg.hBox,
                  Text(
                    LiveStrings.streamSettings.tr(),
                    style:
                        context.bodyLarge.w700.colorExt(AppRole.textPrimary),
                  ),
                  AppSpace.xl.hBox,
                  Row(
                    children: [
                      _coverThumb(),
                      AppSpace.lg.wBox,
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(LiveStrings.streamNameLabel.tr(),
                                style: context.bodySmall
                                    .colorExt(AppRole.textSecondary)),
                            AppSpace.sm.hBox,
                            AppTextField(
                              controller: _name,
                              hint: LiveStrings.streamNameLabel.tr(),
                              maxLength: 60,
                            ),
                          ],
                        ),
                      ),
                    ],
                  ),
                  AppSpace.md.hBox,
                  Align(
                    alignment: AlignmentDirectional.centerStart,
                    child: Text(LiveStrings.streamIntro.tr(),
                        style: context.bodySmall
                            .colorExt(AppRole.textSecondary)),
                  ),
                  AppSpace.sm.hBox,
                  AppTextField(
                    controller: _intro,
                    hint: LiveStrings.streamIntro.tr(),
                    maxLines: 4,
                    maxLength: 150,
                  ),
                  AppSpace.lg.hBox,
                  AppButton(
                    label: StringManager.save.tr(),
                    isLoading: _saving,
                    onPressed: _saving ? null : _save,
                  ),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}
