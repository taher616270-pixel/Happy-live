import 'package:general/src/components/user_tiers/user_tiers.dart';
import 'package:general/src/components/person_look/user_look.dart';
import 'package:general/src/features/room/interactions/room_interactions_strings.dart';
import 'package:general/src/features/room/room_strings.dart';
import 'package:general/src/features/room/room_assets.dart';
import 'dart:math';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/room_scene.dart';

/// A single bottom-bar icon that groups the room's three interactions (lucky
/// number, rock-paper-scissors, dice). Tapping it pops the three icons stacked
/// vertically just above the bar, so a viewer (not on mic / not owner) can fire
/// one in one tap without opening the full tools sheet. Its name is a translation
/// key ([RoomInteractionsStrings.titleKey]).
class RoomInteractionsButton extends StatelessWidget {
  const RoomInteractionsButton({super.key, this.onCover = false});

  /// Over a video (the broadcast's bar): in the same dark disc as the bar's other buttons (black at 55%, a white 16% edge), 48px to tap.
  final bool onCover;

  Map<String, dynamic> _baseUserData(String gameType) => {
        RoomStrings.gameType: gameType,
        "img": MyDataModel.getInstance().profile?.image ?? "",
        "bu": MyDataModel.getInstance().extras.text('bubble'),
        "buId": MyDataModel.getInstance().extras.integer('bubble_id').toString(),
        "sender_level_img": UserTiers.of(MyDataModel.getInstance().extras).senderPlate ?? "",
        "receiver_level_img": UserTiers.of(MyDataModel.getInstance().extras).receiverPlate ?? "",
        "plate": UserLook.of(MyDataModel.getInstance().extras).emblem,
        "name_color": UserLook.of(MyDataModel.getInstance().extras).nameColor,
        'type': 'games',
      };

  void _sendLuckyNum() => RoomChannels.current.sendChat(
        "${Random().nextInt(9)},${Random().nextInt(9)},${Random().nextInt(9)}",
        userData: _baseUserData(RoomStrings.luckyNumGame),
      );

  void _sendRps() => RoomChannels.current.sendChat(
        "${Random().nextInt(3)}",
        userData: _baseUserData(RoomStrings.rps),
      );

  void _sendDice() => RoomChannels.current.sendChat(
        "${Random().nextInt(6)}",
        userData: _baseUserData(RoomStrings.diceGame),
      );

  void open(BuildContext context) {
    showAppBottomSheet(context, bare: true, child: Builder(builder: (sheetCtx) {
        Widget tile(String asset, String label, VoidCallback onTap) {
          return GestureDetector(
            onTap: () {
              Navigator.pop(sheetCtx);
              onTap();
            },
            child: Container(
              margin: EdgeInsets.symmetric(vertical: AppSpace.xs.h),
              padding: EdgeInsets.symmetric(horizontal: AppSpace.lg.w, vertical: AppSpace.sm.h),
              decoration: BoxDecoration(
                color: PinnedColors.card,
                borderRadius: BorderRadius.circular(AppRadius.md.r),
              ),
              child: Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Image.asset(asset, height: 34.h, width: 34.h),
                  AppSpace.md.wBox,
                  TextWidget(
                    label,
                    style:
                        context.bodyMedium.bold.colorExt(PinnedColors.textPrimary),
                  ),
                ],
              ),
            ),
          );
        }

        // Stacked vertically (newest game styles on top), aligned above the bar.
        return Align(
          alignment: Alignment.bottomCenter,
          child: Padding(
            padding: EdgeInsets.only(bottom: AppSpace.lg.h, right: AppSpace.md.w, left: AppSpace.md.w),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.end,
              children: [
                tile(RoomAssets.number12,
                    RoomStrings.luckyNumGame.tr(), _sendLuckyNum),
                tile(RoomAssets.rpsGameIcon,
                    RoomInteractionsStrings.rpsKey.tr(), _sendRps),
                tile(RoomAssets.dices,
                    RoomStrings.diceGame.tr(), _sendDice),
              ],
            ),
          ),
        );
      }));
  }

  @override
  Widget build(BuildContext context) {
    if (onCover) {
      return Semantics(
        button: true,
        label: RoomInteractionsStrings.titleKey.tr(),
        child: GestureDetector(
          behavior: HitTestBehavior.opaque,
          onTap: () => open(context),
          child: SizedBox(
            width: 48,
            height: 48,
            child: Center(
              child: Container(
                key: const ValueKey('room_interactions_disc'),
                width: 40,
                height: 40,
                alignment: Alignment.center,
                decoration: const BoxDecoration(
                  shape: BoxShape.circle,
                  color: AppRole.coverScrimStrong,
                  border: Border.fromBorderSide(BorderSide(color: AppRole.coverScrimBorder)),
                ),
                child: Image.asset(RoomAssets.dices, height: 28, width: 28, color: ColorManager.white),
              ),
            ),
          ),
        ),
      );
    }
    return Semantics(
      button: true,
      label: RoomInteractionsStrings.titleKey.tr(),
      child: GestureDetector(
      onTap: () => open(context),
      child: Image.asset(
        RoomAssets.dices,
        height: 35.h,
        width: 35.h,
        color: ColorManager.white,
      ),
      ),
    );
  }
}

/// The same launcher as an item of the broadcast's (...) sheet (the stage bar has no room for one more button): a circle with the icon and its name
/// below, like the sheet's other items. It closes the sheet, then opens the launcher on the bar's own context.
class RoomInteractionsSheetItem extends StatelessWidget {
  const RoomInteractionsSheetItem({super.key, required this.closeSheet, required this.rootContext});

  final VoidCallback closeSheet;
  final BuildContext rootContext;

  @override
  Widget build(BuildContext context) {
    return Semantics(
      button: true,
      label: RoomInteractionsStrings.titleKey.tr(),
      child: GestureDetector(
        onTap: () {
          closeSheet();
          const RoomInteractionsButton().open(rootContext);
        },
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Container(
              width: 44,
              height: 44,
              alignment: Alignment.center,
              decoration: BoxDecoration(shape: BoxShape.circle, color: AppRole.onDark.withValues(alpha: 0.2)),
              child: Image.asset(RoomAssets.dices, height: 26, width: 26, color: ColorManager.white),
            ),
            AppSpace.sm.hBox,
            ExcludeSemantics(child: Text(RoomInteractionsStrings.titleKey.tr(), style: AppText.caption(context, color: AppRole.onDark))),
          ],
        ),
      ),
    );
  }
}
