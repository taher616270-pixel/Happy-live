import 'package:general/src/core/index.dart';
import 'package:general/src/features/mall/domain/entities/mall_entity.dart';
import 'package:general/src/features/mall/look_preview.dart';
import 'package:general/src/features/mall/mall_strings.dart';
import 'package:general/src/features/mall/presentation/component/held_gate.dart';
import 'package:general/src/features/mall/store_kinds.dart';
import 'package:general/src/features/mall/presentation/component/store_vip_badge.dart';
import 'package:general/src/features/mall/test_mall_bag_param.dart';

/// The ware types of the store that are a picture of a scene, and what each is previewed as: a backdrop has one picture (`image`); a seat shape
/// has two, the open one (`image`) and the locked one (`svg`). The feature that draws the scene can fill the same kinds of the `mall.look_preview`
/// place with its own drawing ([LookPreviewKind.backdrop], [LookPreviewKind.seatShape]); until then the store draws the scene itself.
const Map<int, String> _sceneWareTypes = {30: LookPreviewKind.backdrop, 31: LookPreviewKind.seatShape};

/// What an item of [wareType] is previewed as, or null when the type is not registered as a backdrop or a seat shape in the store (the item
/// then keeps the store's older behaviour: no preview from the tap).
@visibleForTesting
String? sceneKindOf(int wareType) => StoreKinds.has(wareType) ? _sceneWareTypes[wareType] : null;

/// Opens the preview of [item] before it is bought; [onBuy] runs after the preview closes when the buyer taps "Purchase" in it.
Future<void> showStoreLookPreview(
  BuildContext context, {
  required MallEntity item,
  required String kind,
  required VoidCallback onBuy,
}) async {
  final bought = await showGeneralDialog<bool>(
    context: context,
    barrierLabel: '',
    barrierDismissible: true,
    barrierColor: AppRole.shadow(0.6),
    transitionDuration: const Duration(milliseconds: 250),
    pageBuilder: (context, _, __) => StoreLookPreview(item: item, kind: kind),
  );
  if (bought == true) onBuy();
}

/// The full-screen preview: the scene with the item on it, and a purchase button.
class StoreLookPreview extends StatelessWidget {
  const StoreLookPreview({required this.item, required this.kind, super.key});

  final MallEntity item;
  final String kind;

  @override
  Widget build(BuildContext context) {
    final own = lookPreviewFor(
      kind,
      context,
      TestMallBagParam(image: item.image, svg: item.svg, type: item.imageType, name: item.name),
    );
    return Material(
      color: AppRole.shadow(0.92),
      child: Stack(
        fit: StackFit.expand,
        children: [
          own ?? StoreScene(item: item, kind: kind),
          SafeArea(
            child: Column(
              children: [
                Padding(
                  padding: EdgeInsets.symmetric(horizontal: AppSpace.md.w, vertical: AppSpace.sm.h),
                  child: Row(
                    children: [
                      AppIconButton(
                        icon: Icons.close_rounded,
                        onCover: true,
                        semanticLabel: tr(StringManager.close),
                        onPressed: () => Navigator.of(context).pop(false),
                      ),
                      Expanded(
                        child: Text(
                          MallStrings.previewBeforeBuying.tr(),
                          textAlign: TextAlign.center,
                          style: AppText.title(context, color: AppRole.onDark),
                        ),
                      ),
                      AppSpace.section.wBox,
                    ],
                  ),
                ),
                const Spacer(),
                Padding(
                  padding: EdgeInsets.all(AppSpace.lg.w),
                  child: Column(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Row(
                        mainAxisAlignment: MainAxisAlignment.center,
                        children: [
                          Flexible(
                            child: Text(
                              item.name ?? '',
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: AppText.title(context, color: AppRole.onDark),
                            ),
                          ),
                          if (item.vipLevel > 0) ...[
                            AppSpace.sm.wBox,
                            StoreVipBadge(vipLevel: item.vipLevel),
                          ],
                        ],
                      ),
                      AppSpace.sm.hBox,
                      if (item.hasPrice && canBuy(item))
                        AppButton.solid(
                          onTap: () => Navigator.of(context).pop(true),
                          height: 40.h,
                          isLoading: false,
                          title: MallStrings.purchase.tr(),
                          buttonColor: AppRole.accent,
                          borderColor: AppRole.primaryEdge,
                          style: context.bodyMedium.w600.colorExt(AppRole.onAccent),
                        ),
                    ],
                  ),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

/// The store's own drawing of the scene: the backdrop picture across the whole screen with the seats empty on it, or, for a seat shape, a row
/// of its open seats above a row of its locked ones on a plain dark ground.
class StoreScene extends StatelessWidget {
  const StoreScene({required this.item, required this.kind, super.key});

  final MallEntity item;
  final String kind;

  @override
  Widget build(BuildContext context) {
    final isBackdrop = kind == LookPreviewKind.backdrop;
    return Stack(
      fit: StackFit.expand,
      children: [
        if (isBackdrop && (item.image ?? '').isNotEmpty)
          ImageViewWidget(url: item.image ?? '', boxFit: BoxFit.cover, width: double.infinity, height: double.infinity),
        Center(
          child: Padding(
            padding: EdgeInsets.symmetric(horizontal: AppSpace.lg.w),
            child: isBackdrop ? const _SeatRows(rows: 2) : _SeatShapeRows(item: item),
          ),
        ),
      ],
    );
  }
}

class _SeatRows extends StatelessWidget {
  const _SeatRows({required this.rows});

  final int rows;

  @override
  Widget build(BuildContext context) {
    return Column(
      mainAxisSize: MainAxisSize.min,
      children: [
        for (var r = 0; r < rows; r++)
          Padding(
            padding: EdgeInsets.symmetric(vertical: AppSpace.md.h),
            child: Row(
              mainAxisAlignment: MainAxisAlignment.spaceEvenly,
              children: [
                for (var c = 0; c < 4; c++) _EmptySeat(number: r * 4 + c + 1),
              ],
            ),
          ),
      ],
    );
  }
}

class _EmptySeat extends StatelessWidget {
  const _EmptySeat({required this.number});

  final int number;

  @override
  Widget build(BuildContext context) {
    return Column(
      mainAxisSize: MainAxisSize.min,
      children: [
        Container(
          width: 56.w,
          height: 56.w,
          decoration: BoxDecoration(
            shape: BoxShape.circle,
            color: AppRole.onDark.withValues(alpha: 0.25),
            border: Border.all(color: AppRole.onDark.withValues(alpha: 0.45)),
          ),
        ),
        AppSpace.xs.hBox,
        Text('$number', style: AppText.micro(context, color: AppRole.onDark)),
      ],
    );
  }
}

/// A seat shape: its open seats and its locked seats side by side, so the buyer sees both on the same screen.
class _SeatShapeRows extends StatelessWidget {
  const _SeatShapeRows({required this.item});

  final MallEntity item;

  @override
  Widget build(BuildContext context) {
    return Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Expanded(child: _SeatShapeColumn(label: MallStrings.openSeat.tr(), url: item.image ?? '')),
        AppSpace.md.wBox,
        Expanded(child: _SeatShapeColumn(label: MallStrings.lockedSeat.tr(), url: item.svg ?? '')),
      ],
    );
  }
}

class _SeatShapeColumn extends StatelessWidget {
  const _SeatShapeColumn({required this.label, required this.url});

  final String label;
  final String url;

  @override
  Widget build(BuildContext context) {
    return Column(
      mainAxisSize: MainAxisSize.min,
      children: [
        Text(label, style: AppText.title(context, color: AppRole.onDark)),
        AppSpace.md.hBox,
        Wrap(
          alignment: WrapAlignment.center,
          spacing: AppSpace.md.w,
          runSpacing: AppSpace.md.h,
          children: [
            for (var c = 1; c <= 4; c++)
              Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  ImageViewWidget(url: url, width: 56.w, height: 56.w, boxFit: BoxFit.cover, shape: BoxShape.circle),
                  AppSpace.xs.hBox,
                  Text('$c', style: AppText.micro(context, color: AppRole.onDark)),
                ],
              ),
          ],
        ),
      ],
    );
  }
}
