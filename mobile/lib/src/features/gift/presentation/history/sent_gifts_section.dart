import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/gift/gift_strings.dart';
import 'package:general/src/features/gift/presentation/history/gift_history_bloc.dart';
import 'package:general/src/features/gift/presentation/history/gift_history_event.dart';
import 'package:general/src/features/gift/presentation/history/gift_history_state.dart';

/// The gifts a user sent, as a block on the honor tab of their profile.
final UserProfileSection sentGiftsProfileSection = UserProfileSection(
  id: 'sent_gifts',
  order: 0,
  feature: 'gift',
  placement: UserProfilePlacement.honor,
  builder: (context, userId) => SentGiftsBlock(userId: userId),
);

class SentGiftsBlock extends StatefulWidget {
  const SentGiftsBlock({super.key, required this.userId});

  final String userId;

  @override
  State<SentGiftsBlock> createState() => _SentGiftsBlockState();
}

class _SentGiftsBlockState extends State<SentGiftsBlock> {
  late final GiftHistoryBloc _bloc = di<GiftHistoryBloc>()
    ..add(GetGiftHistory(id: widget.userId));

  @override
  void didUpdateWidget(SentGiftsBlock old) {
    super.didUpdateWidget(old);
    if (old.userId != widget.userId) _bloc.add(GetGiftHistory(id: widget.userId));
  }

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: EdgeInsets.only(bottom: AppSpace.xl.h),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            GiftStrings.sentGiftsLabel.tr(),
            style: AppText.title(context, color: ColorManager.textPrimary),
          ),
          AppSpace.sm.hBox,
          BlocBuilder<GiftHistoryBloc, GiftHistoryState>(
            bloc: _bloc,
            buildWhen: (prev, curr) => prev.giftModel != curr.giftModel,
            builder: (context, state) {
              final gifts = state.giftModel ?? [];
              if (gifts.isEmpty) {
                return Padding(
                  padding: EdgeInsets.symmetric(vertical: AppSpace.md.h),
                  child: Center(
                    child: Text(
                      GiftStrings.noGifts.tr(),
                      style: AppText.preview(context, color: ColorManager.secondaryText),
                    ),
                  ),
                );
              }
              return GridView.builder(
                shrinkWrap: true,
                physics: const NeverScrollableScrollPhysics(),
                gridDelegate: SliverGridDelegateWithFixedCrossAxisCount(
                  crossAxisCount: 4,
                  crossAxisSpacing: 8.w,
                  mainAxisSpacing: 8.h,
                  childAspectRatio: 1,
                ),
                itemCount: gifts.length > 8 ? 8 : gifts.length,
                itemBuilder: (context, index) {
                  final gift = gifts[index];
                  return Container(
                    decoration: ColorManager.cardDecoration(
                      borderRadius: BorderRadius.circular(AppRadius.sm.r),
                      boxShadow: [
                        BoxShadow(
                          color: AppRole.textSecondary.withValues(alpha: 0.08),
                          blurRadius: 4,
                          offset: const Offset(0, 2),
                        ),
                      ],
                    ),
                    child: Column(
                      mainAxisAlignment: MainAxisAlignment.center,
                      children: [
                        ImageViewWidget(
                          url: gift.data.img,
                          height: 44.h,
                          width: 44.h,
                          boxFit: BoxFit.contain,
                        ),
                        if (gift.num.isNotEmpty)
                          Text(GiftStrings.multiplier.tr(namedArgs: {'count': gift.num}),
                              style: AppText.micro(context, color: ColorManager.primary)),
                      ],
                    ),
                  );
                },
              );
            },
          ),
        ],
      ),
    );
  }
}
