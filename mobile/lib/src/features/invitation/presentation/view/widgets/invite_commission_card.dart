import 'package:general/src/features/invitation/invitation_number.dart';
import 'package:general/src/features/invitation/invitation_strings.dart';
import 'package:general/src/features/invitation/presentation/bloc/invite_bloc.dart';

import 'package:general/src/core/index.dart';

/// The fill of a chip or a disc laid on the accent: the accent with [alpha] of a layer over it. The layer moves the fill AWAY from
/// the ink, so the ink reads on the chip at least as well as on the accent itself: a light ink gets the dark scrim, a dark ink the
/// lighter of the surface and the text. A layer of the ink would pull the fill toward the text and cost it contrast (white on the
/// default green fell from 5.5:1 on the card to 4.4:1 on its own chip). Of the two layers the one that gives the ink more contrast
/// wins, and the accent itself stays when neither does.
Color _fillOnAccent(double alpha) {
  final ink = AppRole.onAccent;
  final accent = AppRole.accent;
  var best = accent;
  for (final layer in [AppRole.shadow(alpha), _lighterOf(AppRole.surface, AppRole.textPrimary).withValues(alpha: alpha)]) {
    final fill = Color.alphaBlend(layer, accent);
    if (ColorManager.contrastRatio(ink, fill) > ColorManager.contrastRatio(ink, best)) best = fill;
  }
  return best;
}

Color _lighterOf(Color a, Color b) => a.computeLuminance() >= b.computeLuminance() ? a : b;

/// Hero card of the invite screen: big commission percentage, the user's own invite code, and the primary "invite now"
/// action. It is the look's accent, so its ink is the accent's own (`onAccent`), and the controls on it are `onAccent`
/// chips with accent ink: a primary button here would be accent on accent.
class InviteCommissionCard extends StatelessWidget {
  const InviteCommissionCard({super.key, required this.onShare});

  final Future<void> Function() onShare;

  @override
  Widget build(BuildContext context) {
    final code = MyDataModel.getInstance().uidText;
    return Container(
      width: double.infinity,
      padding: EdgeInsets.symmetric(horizontal: AppSpace.lg.w, vertical: AppSpace.xl.h),
      decoration: BoxDecoration(
        color: AppRole.accent,
        borderRadius: BorderRadius.circular(AppRadius.lg.r),
      ),
      child: Column(
        children: [
          BlocBuilder<SendInviteBloc, SendInviteState>(
            bloc: di<SendInviteBloc>(),
            buildWhen: (prev, curr) =>
                prev.getMyEarnInviteSuccess != curr.getMyEarnInviteSuccess,
            builder: (context, state) {
              final percent =
                  state.getMyEarnInviteSuccess?.commissionPercent ?? 0;
              return Column(
                children: [
                  TextWidget(
                    InvitationStrings.commissionPercent.tr(),
                    style: context.bodyMedium
                        .size(15)
                        .colorExt(AppRole.onAccent),
                  ),
                  6.hBox,
                  TextWidget(
                    "${InvitationNumber.text(percent)}%",
                    isTranslate: false,
                    style: context.bodyMedium
                        .size(48)
                        .bold
                        .colorExt(AppRole.onAccent),
                  ),
                ],
              );
            },
          ),
          18.hBox,
          _CodeRow(code: code),
          18.hBox,
          AppButton.styled(
            width: 260.w,
            height: 50.h,
            radius: 30,
            backgroundColor: AppRole.onAccent,
            titleColor: AppRole.accent,
            title: InvitationStrings.inviteNow.tr(),
            onPressed: () => onShare(),
          ),
          14.hBox,
          Row(
            mainAxisAlignment: MainAxisAlignment.spaceEvenly,
            // The labels are words of the reader's language and do not wrap alike (English: two lines, one, two): centred, the short column
            // hung lower and its disc sat below the other two.
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              _ActionIcon(
                icon: Icons.share_outlined,
                label: InvitationStrings.shareInviteCode.tr(),
                onTap: () => onShare(),
              ),
              _ActionIcon(
                icon: Icons.copy_rounded,
                label: InvitationStrings.invitationCode.tr(),
                onTap: () {
                  Clipboard.setData(ClipboardData(text: code));
                  AppToast.success(context, StringManager.theTextHasBeenCopied.tr());
                },
              ),
              _ActionIcon(
                icon: Icons.edit_outlined,
                label: InvitationStrings.fillInInvitationCode.tr(),
                onTap: () => _showRedeemDialog(context),
              ),
            ],
          ),
        ],
      ),
    );
  }

  void _showRedeemDialog(BuildContext context) {
    AppDialog.open<void>(
      context: context,
      builder: (_) => _RedeemDialog(
        onSubmit: (code) {
          if (code.isNotEmpty) {
            di<SendInviteBloc>().add(AddInviteEvent(code: code));
          } else {
            AppToast.error(context, InvitationStrings.enterValidCode.tr());
          }
        },
      ),
    );
  }
}

/// The dialog that takes a friend's invitation code: the kit's dialog and field. It owns the controller, so the controller goes with it.
class _RedeemDialog extends StatefulWidget {
  const _RedeemDialog({required this.onSubmit});

  /// Gets the trimmed code (empty when nothing was typed), after the dialog has closed.
  final void Function(String code) onSubmit;

  @override
  State<_RedeemDialog> createState() => _RedeemDialogState();
}

class _RedeemDialogState extends State<_RedeemDialog> {
  final _controller = TextEditingController();

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return AppDialog(
      title: InvitationStrings.fillInInvitationCode.tr(),
      body: InvitationStrings.enterInvitationCode.tr(),
      content: AppTextField(controller: _controller, hint: InvitationStrings.enterCode.tr()),
      primaryLabel: StringManager.submit.tr(),
      onPrimary: () {
        final code = _controller.text.trim();
        Navigator.of(context).pop();
        widget.onSubmit(code);
      },
    );
  }
}

class _CodeRow extends StatelessWidget {
  const _CodeRow({required this.code});

  final String code;

  @override
  Widget build(BuildContext context) {
    return Container(
      key: const ValueKey('invite_code_chip'),
      padding: EdgeInsets.symmetric(horizontal: AppSpace.lg.w, vertical: AppSpace.md.h),
      decoration: BoxDecoration(
        color: _fillOnAccent(0.12),
        borderRadius: BorderRadius.circular(AppRadius.lg.r),
        border: Border.all(color: AppRole.onAccent.withValues(alpha: 0.3)),
      ),
      child: Row(
        mainAxisAlignment: MainAxisAlignment.center,
        children: [
          TextWidget(
            InvitationStrings.invitationCode.tr(),
            style:
                context.bodyMedium.size(13).colorExt(AppRole.onAccent),
          ),
          8.wBox,
          Flexible(
            child: TextWidget(
              code,
              isTranslate: false,
              overflow: TextOverflow.ellipsis,
              style: context.bodyMedium
                  .size(18)
                  .bold
                  .colorExt(AppRole.onAccent),
            ),
          ),
          6.wBox,
          GestureDetector(
            onTap: () {
              Clipboard.setData(ClipboardData(text: code));
              AppToast.success(context, StringManager.theTextHasBeenCopied.tr());
            },
            child: Icon(
              Icons.copy,
              size: 18.h,
              color: AppRole.onAccent,
            ),
          ),
        ],
      ),
    );
  }
}

class _ActionIcon extends StatelessWidget {
  const _ActionIcon({
    required this.icon,
    required this.label,
    required this.onTap,
  });

  final IconData icon;
  final String label;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return GestureDetector(
      onTap: onTap,
      child: SizedBox(
        width: 90.w,
        child: Column(
          children: [
            Container(
              width: 46.w,
              height: 46.h,
              decoration: BoxDecoration(
                color: _fillOnAccent(0.16),
                shape: BoxShape.circle,
              ),
              child: Icon(icon, color: AppRole.onAccent, size: 22.h),
            ),
            6.hBox,
            TextWidget(
              label,
              maxLines: 2,
              textAlign: TextAlign.center,
              style:
                  context.bodyMedium.size(11).colorExt(AppRole.onAccent),
            ),
          ],
        ),
      ),
    );
  }
}
