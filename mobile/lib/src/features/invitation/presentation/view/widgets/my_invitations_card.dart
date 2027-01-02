import 'package:general/src/features/invitation/invitation_routes.dart';
import 'package:general/src/features/invitation/invitation_strings.dart';
import 'package:general/src/features/invitation/presentation/bloc/invite_bloc.dart';

import 'package:general/src/core/index.dart';

/// "دعوتي" card: invitation totals plus a shortcut to the full invitees list.
class MyInvitationsCard extends StatelessWidget {
  const MyInvitationsCard({super.key});

  @override
  Widget build(BuildContext context) {
    return AppCard(
      padding: EdgeInsets.symmetric(horizontal: AppSpace.lg.w, vertical: AppSpace.lg.h),
      child: BlocBuilder<SendInviteBloc, SendInviteState>(
        bloc: di<SendInviteBloc>(),
        buildWhen: (prev, curr) =>
            prev.getMyEarnInviteRequest != curr.getMyEarnInviteRequest ||
            prev.getMyEarnInviteSuccess != curr.getMyEarnInviteSuccess,
        builder: (context, state) {
          final data = state.getMyEarnInviteSuccess;
          return Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              TextWidget(
                InvitationStrings.myInvitations.tr(),
                style: context.bodyMedium
                    .size(16)
                    .bold
                    .colorExt(AppRole.textPrimary),
              ),
              16.hBox,
              Row(
                children: [
                  _Stat(
                    label: InvitationStrings.totalInvited.tr(),
                    value: data?.totalInvited ?? 0,
                  ),
                  _Stat(
                    label: InvitationStrings.totalEarned.tr(),
                    value: data?.totalEarned ?? 0,
                  ),
                ],
              ),
              12.hBox,
              Row(
                children: [
                  _Stat(
                    label: InvitationStrings.dayInvited.tr(),
                    value: data?.dayInvited ?? 0,
                  ),
                  _Stat(
                    label: InvitationStrings.dayEarned.tr(),
                    value: data?.dayEarned ?? 0,
                  ),
                ],
              ),
              16.hBox,
              AppButton(
                label: InvitationStrings.view.tr(),
                onPressed: () =>
                    Navigator.pushNamed(context, InvitationRoutes.user),
              ),
            ],
          );
        },
      ),
    );
  }
}

class _Stat extends StatelessWidget {
  const _Stat({required this.label, required this.value});

  final String label;
  final int value;

  @override
  Widget build(BuildContext context) {
    return Expanded(
      child: Column(
        children: [
          TextWidget(
            value.toString(),
            isTranslate: false,
            style: context.bodyMedium
                .size(22)
                .bold
                .colorExt(AppRole.accentText),
          ),
          4.hBox,
          TextWidget(
            label,
            textAlign: TextAlign.center,
            style: context.bodyMedium
                .size(12)
                .colorExt(AppRole.textSecondary),
          ),
        ],
      ),
    );
  }
}
