import 'package:general/src/features/daily_prize/daily_prize_strings.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/daily_prize/api.dart';
import 'package:general/src/features/daily_prize/domain/entities/daily_prize_entity.dart';
import 'package:general/src/features/daily_prize/daily_prize_assets.dart';
import 'package:general/src/features/daily_prize/presentation/bloc/daily_prizes_bloc.dart';
import 'package:general/src/features/daily_prize/presentation/view/daily_prize_item.dart';
import 'package:general/src/features/daily_prize/presentation/view/daily_prize_picked.dart';
import 'package:general/src/features/wallet/wallet_assets.dart';

class DailyPrizeDialog extends StatefulWidget {
  final bool isNeedCompleteInfoDialog;

  const DailyPrizeDialog({super.key, required this.isNeedCompleteInfoDialog});

  @override
  State<DailyPrizeDialog> createState() => _DailyPrizeDialogState();
}

class _DailyPrizeDialogState extends State<DailyPrizeDialog> {
  bool _warmed = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    // the coin days draw the app's baked coin: decode it (and the header's gift) before the first frame of the week, so no day opens as an empty square
    if (!_warmed) {
      _warmed = true;
      precacheImage(AssetImage(WalletAssets.coin), context);
      precacheImage(AssetImage(DailyPrizeAssets.dailyPrize), context);
    }
  }

  @override
  Widget build(BuildContext context) {
    return BlocConsumer<DailyPrizesBloc, DailyPrizesState>(
      bloc: di<DailyPrizesBloc>(),
      listener: (context, state) {
        if (state.requestStateOpenPrize.isLoaded) {
          final entity = state.dailyPrizesEntity;
          final currentDay = entity?.currentDay ?? 0;
          final gifts = entity?.gifts;
          if (gifts != null && currentDay > 0 && currentDay <= gifts.length) {
            Navigator.pop(context);
            // the day was counted but it has no prize: no prize window, only the words
            if (gifts[currentDay - 1].gift.hasNoPrize) {
              AppToast.success(context, DailyPrizeStrings.noGiftsToday.tr());
              return;
            }
            AppDialog.open(
              context: context,
              builder: (context) => Dialog(
                backgroundColor: ColorManager.transparent,
                child: DailyPrizePicked(
                  image: gifts[currentDay - 1].gift.image,
                  name: _label(gifts[currentDay - 1].gift) ?? gifts[currentDay - 1].gift.name,
                ),
              ),
            );
          }
          return;
        }

        if (state.requestStateOpenPrize.isError) {
          AppToast.error(context, state.openPrizeMessage);
          Navigator.pop(context);

          return;
        }
      },
      builder: (context, state) {
        return AppAsyncView(
          reqState: state.requestStateGetPrize,
          title: StringManager.noDataYet.tr(),
          subTitle: StringManager.noDataYet.tr(),
          child: _buildDialogContent(context, state),
        );
      },
    );
  }

  Widget _buildDialogContent(BuildContext context, DailyPrizesState state) {
    return Container(
      // height: ScreenUtil().screenHeight * 0.47,
      width: ScreenUtil().screenWidth,
      decoration: BoxDecoration(
        color: ColorManager.surfaceCardColor,
        borderRadius: AppRadius.lg.radius,
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        mainAxisSize: MainAxisSize.min,
        children: [
          _buildHeaderText(context, state.dailyPrizesEntity?.totalDays?? 0),
          AppSpace.xxl.hBox,
          _row(context, state, [1, 2, 3, 4]),
          AppSpace.xs.hBox,
          _row(context, state, [5, 6, 7]),
          AppSpace.xxl.hBox,
          _buildClaimButton(context, state),
          for (final action in dailyPrizeActionSlot.visible()) ...[
            AppSpace.md.hBox,
            Center(child: action.builder(context)),
          ],
          AppSpace.xxl.hBox,
        ],
      ),
    );
  }

  Widget _buildHeaderText(BuildContext context, int totalDays) {
    // Per-theme header: [primary]/[buttonTextColor] branch on the active
    // variant, so the dialog renders each theme's own palette (golden dark,
    // orange-beige, blue-white, pink) with no per-theme special cases.
    // The text sits at the START edge. The colour holds full strength under it (so the theme's on-primary text keeps its own contrast
    // there) and fades toward the picture at the END edge; the fade flips with the language.
    final headerGradient = LinearGradient(
      begin: AlignmentDirectional.centerStart,
      end: AlignmentDirectional.centerEnd,
      colors: [ColorManager.primary, ColorManager.primary, ColorManager.background],
      stops: const [0.0, 0.7, 1.0],
    );
    final headerTextColor = ColorManager.buttonTextColor;

    return Container(
      decoration: BoxDecoration(
        borderRadius: BorderRadius.only(
          topLeft: AppRadius.lg.radiusCircular,
          topRight: AppRadius.lg.radiusCircular,
        ),
        gradient: headerGradient,
      ),
      padding: context.paddingOnly(start: AppSpace.xl, top: AppSpace.xl, end: AppSpace.xl, bottom: AppSpace.sm),
      child: Align(
        alignment: AlignmentDirectional.centerStart,
        child: Row(
          mainAxisAlignment: MainAxisAlignment.spaceBetween,
          children: [
            Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                TextWidget(
                  textAlign: TextAlign.center,
                  DailyPrizeStrings.loginPrize.tr(),
                  style: context.titleLarge.w400.colorExt(headerTextColor),
                ),
                TextWidget(
                  textAlign: TextAlign.center,
                  DailyPrizeStrings.youHaveCheckedDays
                      .tr(namedArgs: {'day': totalDays.toString()}),
                  isTranslate: false,
                  style: context.bodySmall.w600.colorExt(headerTextColor),
                ),
              ],
            ),
            Image.asset(
              DailyPrizeAssets.dailyPrize,
              scale: 4.5,
            ),
          ],
        ),
      ),
    );
  }

  Widget _row(
    BuildContext context,
    DailyPrizesState state,
    List<int> days,
  ) {
    return Padding(
      padding: context.paddingSymmetric(horizontal: AppSpace.lg),
      child: Row(
        mainAxisAlignment: MainAxisAlignment.spaceAround,
        // every day is one cell of the same width, in the same four columns; a short last row leaves its empty cells at the end
        children: [
          for (var i = 0; i < 4; i++)
            Expanded(child: i < days.length ? _dailyPrize(days[i], state) : const SizedBox.shrink()),
        ],
      ),
    );
  }

  Widget _dailyPrize(int day, DailyPrizesState state) {
    final entity = state.dailyPrizesEntity;
    final currentDay = entity?.currentDay ?? 0;
    final isReceived = entity?.isReceived ?? false;

    final isThisDay = currentDay == day;
    final isPastDay = currentDay > day;

    final isTodayReceived = isThisDay && isReceived;

    final isPreviousDayReceived = isPastDay;

    final showCheck = isTodayReceived || isPreviousDayReceived;

    final gift = (entity != null && day <= entity.gifts.length) ? entity.gifts[day - 1].gift : null;

    return DailyPrizeItem(
      day: day,
      isThisDay: isThisDay,
      isLastDay: isPastDay,
      takenPrize: showCheck,
      image: gift?.image ?? '',
      name: _label(gift),
    );
  }

  /// A coin prize reads "<grouped amount> <the language's word for coins>" from the app's own translation; any other prize keeps the server's words.
  static String? _label(GiftEntity? gift) {
    final amount = gift?.amount;
    if (gift == null || amount == null || amount <= 0 || gift.image != DailyPrizeItem.coinImage) return gift?.name;
    return '${AppNum.full(amount)} ${DailyPrizeStrings.coins.tr()}';
  }

  Widget _buildClaimButton(BuildContext context, DailyPrizesState state) {
    return Row(
      mainAxisAlignment: MainAxisAlignment.center,
      children: [
        AppButton.styled(
          onPressed: () {
            final entity = state.dailyPrizesEntity;
            final currentDay = entity?.currentDay ?? 0;
            final result = entity?.gifts;

            if (entity?.isReceived == true) {
              AppToast.error(context, DailyPrizeStrings.receivedGift.tr());
            } else if (result != null &&
                currentDay > 0 &&
                currentDay <= result.length) {
              di<DailyPrizesBloc>().add(OpenDailyPrizesEvent());
            } else {
              AppToast.error(context, DailyPrizeStrings.noGiftsToday.tr());
            }
          },
          isLoading: state.requestStateOpenPrize.isLoading,
          title: DailyPrizeStrings.claim.tr(),
          width: ScreenUtil().screenWidth * 0.4,
          height: 45.h,
          backgroundColor: ColorManager.primary,
          titleColor: ColorManager.buttonTextColor,
        ),
      ],
    );
  }
}
