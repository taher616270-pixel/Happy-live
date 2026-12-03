import 'package:general/src/features/gift/gift_strings.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/gift/data/model/gift_supporter.dart';

/// «الداعمين» on a visitor's profile: the supporters' pictures only, in rank
/// order, and a «>» that opens the full list. The support amounts live on that
/// list, never here (app#190).
class SupportersBlock extends StatelessWidget {
  final List<GiftSupporter> supporters;
  final VoidCallback onOpenAll;
  final void Function(GiftSupporter supporter) onOpenSupporter;

  static const int maxAvatars = 8;

  const SupportersBlock({
    super.key,
    required this.supporters,
    required this.onOpenAll,
    required this.onOpenSupporter,
  });

  @override
  Widget build(BuildContext context) {
    final shown = supporters.take(maxAvatars).toList();
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        InkWell(
          key: const ValueKey('supporters-open-all'),
          onTap: onOpenAll,
          child: Row(
            children: [
              Container(
                width: 4.w,
                height: 18.h,
                decoration: BoxDecoration(
                  color: ColorManager.primary,
                  borderRadius: BorderRadius.circular(AppRadius.sm.r),
                ),
              ),
              AppSpace.sm.wBox,
              Text(
                GiftStrings.supporters.tr(),
                style: AppText.title(context, color: ColorManager.textPrimary),
              ),
              const Spacer(),
              Icon(
                Icons.chevron_right_rounded,
                color: ColorManager.secondaryText,
                size: 24.r,
              ),
            ],
          ),
        ),
        AppSpace.sm.hBox,
        if (shown.isEmpty)
          Padding(
            padding: EdgeInsets.symmetric(vertical: AppSpace.md.h),
            child: Center(
              child: Text(
                StringManager.noDataYet.tr(),
                style: AppText.preview(context, color: ColorManager.secondaryText),
              ),
            ),
          )
        else
          SizedBox(
            height: 52.r,
            child: ListView.separated(
              scrollDirection: Axis.horizontal,
              itemCount: shown.length,
              separatorBuilder: (_, __) => AppSpace.md.wBox,
              itemBuilder: (context, index) {
                final supporter = shown[index];
                return GestureDetector(
                  key: ValueKey('supporter-avatar-$index'),
                  onTap: () => onOpenSupporter(supporter),
                  child: UserImage(
                    image: supporter.image ?? '',
                    displayName: supporter.name ?? '',
                    imageSize: 52.r,
                  ),
                );
              },
            ),
          ),
      ],
    );
  }
}
