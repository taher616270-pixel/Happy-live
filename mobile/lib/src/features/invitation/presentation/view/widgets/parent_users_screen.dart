import 'package:general/src/features/invitation/invitation_strings.dart';
import 'package:general/src/features/invitation/presentation/bloc/invite_bloc.dart';
import 'package:general/src/features/invitation/presentation/view/widgets/user_info_card.dart';

import 'package:general/src/core/index.dart';

class ParentUsersScreen extends StatefulWidget {
  const ParentUsersScreen({
    super.key,
  });

  @override
  State<ParentUsersScreen> createState() => _ParentUsersScreenState();
}

class _ParentUsersScreenState extends State<ParentUsersScreen> {
  @override
  void initState() {
    di<SendInviteBloc>()
        .add(GetEarnInviteUserEvent());

    super.initState();
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar:  AppBarWidget(
        title: InvitationStrings.invitation.tr(),
      ),
      body: BlocBuilder<SendInviteBloc, SendInviteState>(
        bloc: di<SendInviteBloc>(),
        buildWhen: (prev, curr) => prev.getInviteUserRequest != curr.getInviteUserRequest || prev.getInviteUserSuccess != curr.getInviteUserSuccess,
        builder: (BuildContext context, SendInviteState state) {
          // NOTE: this widget is the Scaffold BODY. Wrapping the list in
          // Expanded here attached a Flexible directly under the Scaffold's
          // CustomMultiChildLayout once the state flipped to loaded ->
          // "MultiChildLayoutParentData is not a subtype of FlexParentData"
          // (Crashlytics, 333 events/5d). The body slot is already bounded,
          // so the ListView needs no Expanded at all.
          final users = state.getInviteUserSuccess ?? const [];
          return AppAsyncView(
            reqState: state.getInviteUserRequest,
            title: '',
            subTitle: '',
            // The list is the earnings of the inviter, one row per charge of a friend he invited: with none
            // yet, the kit's quiet empty state says what will appear and when.
            childEmpty: const AppEmptyState(
              icon: Icons.group_add_outlined,
              circled: true,
              title: InvitationStrings.noEarnings,
              message: InvitationStrings.noEarningsHint,
            ),
            child: ListView.builder(
              itemCount: users.length,
              itemBuilder: (context, i) {
                return UserDetailsForParent(
                  data: users[i],
                );
              },
            ),
          );
        },
      ),
    );
  }
}
