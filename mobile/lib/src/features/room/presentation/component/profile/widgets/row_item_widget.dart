import 'package:general/src/core/index.dart';

class RowItemWidget extends StatelessWidget {
  const RowItemWidget({super.key, this.widget, this.title});

  final Widget? widget;
  final String? title;
  @override
  Widget build(BuildContext context) {
    return Container(
      height: 65.h,
      padding: context.paddingSymmetric(horizontal: 10),
      decoration: BoxDecoration(
        color: ColorManager.white,
        borderRadius: 10.radius,
      ),
      child: Row(
        children: [
          TextWidget(
            title ?? '',
            style: context.bodyLarge.colorExt(PinnedColors.textPrimary),
          ),
          const Spacer(),
          widget ?? const SizedBox(),
          AppSpace.md.wBox,
          const Icon(
            Icons.arrow_forward_ios_outlined,
            color: ColorManager.grey,
          )
        ],
      ),
    );
  }
}
