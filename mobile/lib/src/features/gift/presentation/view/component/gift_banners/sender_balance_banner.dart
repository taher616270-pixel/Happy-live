import 'package:general/src/features/gift/gift_assets.dart';
import 'package:general/src/features/gift/gift_colors.dart';
import 'dart:ui' as ui;
import 'package:general/src/core/index.dart';

class SenderBalanceBanner extends StatefulWidget {
  final String giftPrice;
  const SenderBalanceBanner({super.key, required this.giftPrice});

  @override
  State<SenderBalanceBanner> createState() => _SenderBalanceBannerState();
}

class _SenderBalanceBannerState extends State<SenderBalanceBanner>
    with SingleTickerProviderStateMixin {
  late AnimationController _controller;

  @override
  void initState() {
    super.initState();
    _controller = AnimationController(
      duration: const Duration(seconds: 2),
      vsync: this,
    );
    _controller.forward();
  }

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return AnimatedBuilder(
      animation: _controller,
      builder: (context, child) {
        if (_controller.value == 0) {
          return const SizedBox.shrink();
        }

        return Align(
          alignment: AlignmentDirectional.topEnd,
          child: SlideTransition(
            position: Tween<Offset>(
              begin: const Offset(1.0, 0.0),
              end: Offset.zero,
            ).animate(
              CurvedAnimation(
                parent: _controller,
                curve: Curves.easeInOut,
              ),
            ),
            child: Container(
              padding: EdgeInsets.only(
                left: 10.w,
                right: 5.w,
                top: 5.h,
                bottom: 5.h,
              ),
              decoration: BoxDecoration(
                borderRadius: BorderRadius.only(
                  topLeft: Radius.circular(AppRadius.xl.r),
                  bottomLeft: Radius.circular(AppRadius.xl.r),
                ),
                gradient: LinearGradient(
                  colors: GiftColors.senderBalanceTintBannerColors,
                ),
              ),
              child: Directionality(
                textDirection: ui.TextDirection.ltr,
                child: Row(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    PlaceWidget('wallet.coin_icon', args: {'height': 20.h, 'width': 20.h, 'fallbackAsset': GiftAssets.coinIcon}),
                    SizedBox(width: AppSpace.xs.w),
                    Text(
                      AppNum.adaptive(widget.giftPrice, floor: true),
                      style: AppText.body(context, color: AppRole.onDark),
                    ),
                  ],
                ),
              ),
            ),
          ),
        );
      },
    );
  }
}
