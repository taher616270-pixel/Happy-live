import 'package:general/src/features/invitation/invitation_strings.dart';
import 'package:share_plus/share_plus.dart';
import 'package:general/src/core/services/dynamic_link_handler.dart';
import 'package:general/src/features/invitation/presentation/bloc/invite_bloc.dart';
import 'package:general/src/features/invitation/presentation/view/widgets/invite_commission_card.dart';
import 'package:general/src/features/invitation/presentation/view/widgets/invite_income_card.dart';
import 'package:general/src/features/invitation/presentation/view/widgets/my_invitations_card.dart';
import 'package:general/src/features/invitation/presentation/view/widgets/invite_rules_card.dart';

import 'package:general/src/core/index.dart';

class InviteBonusScreen extends StatefulWidget {
  const InviteBonusScreen({super.key});

  @override
  State<InviteBonusScreen> createState() => _InviteBonusScreenState();
}

class _InviteBonusScreenState extends State<InviteBonusScreen> {
  @override
  void initState() {
    super.initState();
    final bloc = di<SendInviteBloc>();
    if (!bloc.state.explainInviteRequest.isLoaded) {
      bloc.add(ExplainInviteEvent());
    }
    if (!bloc.state.getMyEarnInviteRequest.isLoaded) {
      bloc.add(GetMyEarnInviteEvent());
    }
  }

  Future<void> _shareCode() async {
    final code = MyDataModel.getInstance().uidText;
    final link = await DynamicLinkHandler.instance.buildShareLink(
      'invitation_code_${DynamicLinkHandler.encodePayload(code)}',
    );
    await SharePlus.instance.share(ShareParams(uri: Uri.parse(link)));
  }

  /// The toast of one request: "please wait" while it runs, then the sentence the server answered with, green when it paid, red when it
  /// refused.
  void _toast(BuildContext context, RequestState request, String message) {
    if (request.isLoading) {
      AppToast.show(context, '', tone: AppToastTone.success, loading: true);
    } else if (request.isLoaded) {
      AppToast.success(context, message);
    } else if (request.isError) {
      AppToast.error(context, message);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: ColorManager.scaffoldBg,
      appBar: AppBarWidget(title: InvitationStrings.invitation.tr()),
      // One listener per request, each on its own request: a request state stays "loaded" or "error" until that same request runs again,
      // so one listener over both read the first request that had ever settled and toasted ITS sentence for every later action.
      body: MultiBlocListener(
        listeners: [
          BlocListener<SendInviteBloc, SendInviteState>(
            bloc: di<SendInviteBloc>(),
            listenWhen: (prev, curr) => prev.extractCoinsRequest != curr.extractCoinsRequest,
            listener: (context, state) => _toast(context, state.extractCoinsRequest, state.extractCoinsMessage),
          ),
          BlocListener<SendInviteBloc, SendInviteState>(
            bloc: di<SendInviteBloc>(),
            listenWhen: (prev, curr) => prev.addInviteRequest != curr.addInviteRequest,
            listener: (context, state) => _toast(context, state.addInviteRequest, state.addInviteMessage),
          ),
        ],
        child: SafeArea(
          child: SingleChildScrollView(
            padding: context.paddingSymmetric(horizontal: 16.w, vertical: 8.h),
            child: Column(
              children: [
                8.hBox,
                InviteCommissionCard(onShare: _shareCode),
                16.hBox,
                const InviteIncomeCard(),
                16.hBox,
                const MyInvitationsCard(),
                16.hBox,
                const InviteRulesCard(),
                16.hBox,
              ],
            ),
          ),
        ),
      ),
    );
  }
}
