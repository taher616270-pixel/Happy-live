import 'package:general/src/core/index.dart';

class MonthlyDataItemWidget extends StatelessWidget {
  final String title;
  final String? subTitle;
  final dynamic icon;
  final dynamic subIcon;
  final String? value;
  final Color textColor;
  final double? scale;
  final void Function()? onTap;

  const MonthlyDataItemWidget({
    super.key,
    required this.title,
    this.value,
    this.onTap,
    this.subTitle,
    this.scale,
    this.subIcon,
    required this.icon,
    required this.textColor,
  });

  @override
  Widget build(BuildContext context) {
    return Expanded(
      child: GestureDetector(
        onTap: onTap,
        child: Container(
          padding: context.paddingAll(10),
          decoration: BoxDecoration(
            color: AppRole.surface,
            borderRadius: 8.radius,
            boxShadow: [
              BoxShadow(
                color: AppRole.shadow(0.8), // Shadow color
                // offset: const Offset(1, 1), // Shadow offset (x, y)
                // blurRadius: 1, // Spread of the shadow
                // spreadRadius: 1, // Intensity around the edges
              ),
            ],
          ),
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              // the figures take the room the icon leaves; a long title is cut, never pushed past the tile (it overflowed with the icon drawn)
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      children: [
                        Flexible(
                          child: TextWidget(
                            title,
                            maxLines: 2,
                            overflow: TextOverflow.ellipsis,
                            style: context.bodyMedium.size(12).colorExt(ColorManager.secondaryText),
                          ),
                        ),
                        subIcon ?? const SizedBox(),
                      ],
                    ),
                    SizedBox(
                      //  width: 60.w,
                      height: 30.h,
                      child: FittedBox(
                        child: TextWidget(
                          value ?? 0.toString(),
                          style: context.bodyMedium.colorExt(textColor).size(18),
                          // overflow: TextOverflow.ellipsis,
                        ),
                      ),
                    ),
                  ],
                ),
              ),
              (icon is String) ? Image.asset(icon, scale: scale ?? 4) : icon,
            ],
          ),
        ),
      ),
    );
  }
}
