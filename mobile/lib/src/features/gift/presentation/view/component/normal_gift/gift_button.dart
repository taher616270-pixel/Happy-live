import 'package:general/src/features/gift/presentation/gift_sheet_frame.dart';
import 'package:general/src/core/base/look.dart';
import 'package:general/src/features/gift/gift_look.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/gift/domain/gift_transport.dart';
import 'package:general/src/features/animated_media/widgets/show_svga.dart';
import 'package:general/src/features/gift/presentation/gift.dart';

class GiftButton extends StatelessWidget {
  const GiftButton(
      {required this.myDataModel, required this.transport, super.key});

  final MyDataModel myDataModel;

  /// Where the gift goes; the place that draws the button builds it.
  final GiftTransport transport;

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: () {
        showGiftSheet<void>(
          context,
          GiftScreen(
            myDataModel: myDataModel,
            isSingleUser: false,
            userId: null,
            userImage: null,
            userName: null,
            transport: transport,
          ),
        );
      },
      child: LookBuilder<GiftButtonLook>(
        point: GiftButtonLook.point,
        builder: (context, chosen) {
          final look = chosen ?? GiftButtonLook.classic;
          return ShowSVGA(
            svgaAssetPath: look.asset,
            width: look.size.w,
            height: look.size.h,
            fit: look.fit,
            pauseWhenHidden: true,
          );
        },
      ),
    );
  }
}
