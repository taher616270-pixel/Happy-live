import 'package:general/src/features/invitation/invitation_strings.dart';
import 'package:general/src/features/invitation/presentation/bloc/invite_bloc.dart';

import 'package:general/src/core/index.dart';

/// The ink of a coin amount: the coin's gold where gold reads on the card, the text ink where it does not (gold on a white
/// card is 1.5:1). An amount this size is large text, which needs 3:1.
Color get _coinInk => ColorManager.readableInk(AppRole.gold, [AppRole.surface], minRatio: 3);

/// "دخل دعوتي" card: shows the accumulated commission balance and the manual
/// "استخراج الكوينز" action gated by the withdrawal limit.
class InviteIncomeCard extends StatelessWidget {
  const InviteIncomeCard({super.key});

  @override
  Widget build(BuildContext context) {
    return _TitledCard(
      title: InvitationStrings.myInviteIncome.tr(),
      child: BlocBuilder<SendInviteBloc, SendInviteState>(
        bloc: di<SendInviteBloc>(),
        buildWhen: (prev, curr) =>
            prev.getMyEarnInviteRequest != curr.getMyEarnInviteRequest ||
            prev.getMyEarnInviteSuccess != curr.getMyEarnInviteSuccess ||
            prev.extractCoinsRequest != curr.extractCoinsRequest,
        builder: (context, state) {
          final data = state.getMyEarnInviteSuccess;
          final income = data?.claimableIncome ?? 0;
          final limit = data?.withdrawalLimit ?? 50000;
          final canExtract = income > 0;

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              TextWidget(
                InvitationStrings.claimableNow.tr(),
                textAlign: TextAlign.center,
                style: context.bodyMedium
                    .size(13)
                    .colorExt(AppRole.textSecondary),
              ),
              8.hBox,
              Row(
                mainAxisAlignment: MainAxisAlignment.center,
                crossAxisAlignment: CrossAxisAlignment.center,
                children: [
                  PlaceWidget('wallet.coin_icon', args: {'size': 30.h}),
                  8.wBox,
                  TextWidget(
                    income.toString(),
                    isTranslate: false,
                    style: context.bodyMedium
                        .size(34)
                        .bold
                        .colorExt(_coinInk),
                  ),
                ],
              ),
              12.hBox,
              AppButton(
                label: InvitationStrings.extractCoins.tr(),
                isLoading: state.extractCoinsRequest.isLoading,
                onPressed: canExtract
                    ? () => di<SendInviteBloc>().add(ExtractInviteCoinsEvent())
                    : null,
              ),
              8.hBox,
              TextWidget(
                "${InvitationStrings.extractUpTo.tr()} $limit ${InvitationStrings.coinsPerRequest.tr()}",
                isTranslate: false,
                textAlign: TextAlign.center,
                style: context.bodyMedium
                    .size(11)
                    .colorExt(AppRole.textSecondary),
              ),
              if (!canExtract) ...[
                6.hBox,
                TextWidget(
                  InvitationStrings.noIncomeToExtract.tr(),
                  textAlign: TextAlign.center,
                  style: context.bodyMedium
                      .size(11)
                      .colorExt(AppRole.textSecondary),
                ),
              ],
            ],
          );
        },
      ),
    );
  }
}

class _TitledCard extends StatelessWidget {
  const _TitledCard({required this.title, required this.child});

  final String title;
  final Widget child;

  @override
  Widget build(BuildContext context) {
    return AppCard(
      padding: EdgeInsets.symmetric(horizontal: AppSpace.lg.w, vertical: AppSpace.lg.h),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          TextWidget(
            title,
            style: context.bodyMedium
                .size(16)
                .bold
                .colorExt(AppRole.textPrimary),
          ),
          14.hBox,
          child,
        ],
      ),
    );
  }
}
