import 'package:general/src/features/family/family_strings.dart';
import 'package:general/src/core/index.dart';

class IndicatorRowWidget extends StatelessWidget {
  const IndicatorRowWidget({super.key, this.onTap, required this.title});

  final VoidCallback? onTap;
  final String title;

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: onTap,
      child: ConstrainedBox(
        constraints: BoxConstraints(minHeight: 48.h),
        child: Row(
          children: [
            Expanded(child: TextWidget(title, style: AppText.body(context))),
            // the chevron is a "view all": the word beside it, the accent ink, a 48dp touch target
            if (onTap != null) ...[
              TextWidget(
                FamilyStrings.viewAll,
                key: const ValueKey('family_view_all'),
                style: context.bodyMedium
                    .size(13)
                    .w500
                    .colorExt(AppRole.accentText),
              ),
              AppSpace.xs.wBox,
              ForwardChevron(size: 16.w, color: AppRole.accentText),
            ],
          ],
        ),
      ),
    );
  }
}
