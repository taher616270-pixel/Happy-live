import 'package:general/src/features/invitation/invitation_strings.dart';
import 'package:general/src/features/invitation/presentation/bloc/invite_bloc.dart';

import 'package:general/src/core/index.dart';

/// "قواعد الدعوة" card: renders the admin-authored rules text (explain-invitation).
class InviteRulesCard extends StatelessWidget {
  const InviteRulesCard({super.key});

  @override
  Widget build(BuildContext context) {
    return AppCard(
      padding: EdgeInsets.symmetric(horizontal: AppSpace.lg.w, vertical: AppSpace.lg.h),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Icon(Icons.menu_book_rounded,
                  color: AppRole.accentText, size: 20.h),
              8.wBox,
              TextWidget(
                InvitationStrings.invitationRules.tr(),
                style: context.bodyMedium
                    .size(16)
                    .bold
                    .colorExt(AppRole.textPrimary),
              ),
            ],
          ),
          12.hBox,
          BlocBuilder<SendInviteBloc, SendInviteState>(
            bloc: di<SendInviteBloc>(),
            buildWhen: (prev, curr) =>
                prev.explainInviteRequest != curr.explainInviteRequest ||
                prev.explainInviteSuccess != curr.explainInviteSuccess,
            builder: (context, state) {
              return AppAsyncView(
                reqState: state.explainInviteRequest,
                title: '',
                subTitle: '',
                child: TextWidget(
                  state.explainInviteSuccess.toString(),
                  isTranslate: false,
                  textAlign: TextAlign.start,
                  overflow: TextOverflow.fade,
                  style: context.bodyMedium
                      .size(14)
                      .w400
                      .colorExt(AppRole.textPrimary),
                ),
              );
            },
          ),
        ],
      ),
    );
  }
}
