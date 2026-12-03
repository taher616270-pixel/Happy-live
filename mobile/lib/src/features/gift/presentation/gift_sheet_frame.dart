import 'package:general/src/core/index.dart';

/// Opens the gifts box (the screen [sheet]) as a bottom sheet. The box sits at the bottom; every empty place of the screen above it and
/// beside it closes it with one tap, and a drag down closes it too. A tap inside the box never closes it.
Future<T?> showGiftSheet<T>(BuildContext context, Widget sheet) =>
    showAppBottomSheet<T>(context, bare: true, barrierColor: ColorManager.transparent, child: GiftSheetFrame(child: sheet));

/// The full-screen frame of the gifts box. It does not rely on the route's own barrier (a transparent one, under whatever the place draws
/// over it): the frame itself catches the tap on the empty part, and a layer under the box absorbs the taps that fall on the box's own gaps.
class GiftSheetFrame extends StatelessWidget {
  const GiftSheetFrame({required this.child, super.key});

  final Widget child;

  @override
  Widget build(BuildContext context) {
    return SizedBox.expand(
      child: Stack(
        children: [
          Positioned.fill(
            child: GestureDetector(
              key: const ValueKey('gift_sheet_outside'),
              behavior: HitTestBehavior.opaque,
              onTap: () => Navigator.of(context).maybePop(),
            ),
          ),
          Align(
            alignment: Alignment.bottomCenter,
            child: GestureDetector(
              key: const ValueKey('gift_sheet_inside'),
              behavior: HitTestBehavior.opaque,
              onTap: () {},
              child: child,
            ),
          ),
        ],
      ),
    );
  }
}
