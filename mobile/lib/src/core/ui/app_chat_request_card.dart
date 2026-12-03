import 'package:general/src/core/index.dart';

/// Where a request stands, as the card draws it.
enum AppChatRequestState {
  /// Waiting for the other side (neutral chip with a clock).
  pending,

  /// Accepted (the accent chip and a 1.5 dp accent edge).
  accepted,

  /// Declined (neutral chip with a cross: a decline is not an error, so never red).
  declined,

  /// No longer open (neutral chip).
  expired,
}

/// The card of a request inside a conversation (a couple, a family, a friend...): the same structure for both sides. It is a card of its
/// own, so put it inside `AppMessageShell(bare: true)` which keeps the side, the time and the ticks. Nothing here sends or loads: the
/// caller passes the texts (already in the user's language) and the callbacks.
class AppChatRequestCard extends StatelessWidget {
  const AppChatRequestCard({
    super.key,
    required this.icon,
    required this.title,
    required this.subtitle,
    required this.state,
    required this.stateLabel,
    this.rowLabel,
    this.rowValue,
    this.note,
    this.acceptLabel,
    this.declineLabel,
    this.onAccept,
    this.onDecline,
    this.acceptLoading = false,
    this.declineLoading = false,
    this.onTap,
  });

  /// The picture of the request (48 dp tile, the picture is drawn 40 dp inside it).
  final Widget icon;
  final String title;

  /// Who asked whom ("You sent a request to Sara").
  final String subtitle;
  final AppChatRequestState state;

  /// The words of the chip ("Waiting for approval", "Accepted").
  final String stateLabel;

  /// The kind of the request ("Relation type" : "Friend"); both null draws no row.
  final String? rowLabel;
  final String? rowValue;

  /// The small line under the chip (seen / not seen yet, the result).
  final String? note;

  /// Both buttons or none: the side that has to answer.
  final String? acceptLabel;
  final String? declineLabel;
  final VoidCallback? onAccept;
  final VoidCallback? onDecline;
  final bool acceptLoading;
  final bool declineLoading;
  final VoidCallback? onTap;

  bool get _hasActions => state == AppChatRequestState.pending && acceptLabel != null && declineLabel != null;

  IconData get _stateIcon => switch (state) {
    AppChatRequestState.pending => Icons.schedule_rounded,
    AppChatRequestState.accepted => Icons.check_rounded,
    AppChatRequestState.declined => Icons.close_rounded,
    AppChatRequestState.expired => Icons.timer_off_outlined,
  };

  @override
  Widget build(BuildContext context) {
    final bool accepted = state == AppChatRequestState.accepted;
    final bool declined = state == AppChatRequestState.declined;
    final double width = (MediaQuery.sizeOf(context).width * 0.78).clamp(0.0, 300.0.w);
    final BorderRadius radius = AppRadius.lg.radius;
    final Color edge = accepted ? AppRole.accentEdge : AppRole.border;

    final Widget tile = Opacity(
      opacity: declined ? 0.7 : 1,
      child: Container(
        width: 48.w,
        height: 48.w,
        decoration: BoxDecoration(
          color: declined ? AppRole.surfaceSunken : AppRole.accentSoft,
          borderRadius: AppRadius.md.radius,
        ),
        alignment: Alignment.center,
        child: SizedBox(width: 40.w, height: 40.w, child: icon),
      ),
    );

    final Widget chip = AnimatedSwitcher(
      duration: const Duration(milliseconds: 150),
      child: AppChip(
        key: ValueKey(state),
        label: stateLabel,
        icon: _stateIcon,
        tone: accepted ? AppChipTone.accent : AppChipTone.neutral,
      ),
    );

    return Semantics(
      container: true,
      label: '$title. $subtitle. $stateLabel${note == null ? '' : '. $note'}',
      child: ConstrainedBox(
        constraints: BoxConstraints(maxWidth: width),
        child: Material(
          color: AppRole.surface,
          shape: RoundedRectangleBorder(
            borderRadius: radius,
            side: BorderSide(color: edge, width: accepted ? 1.5 : 1),
          ),
          clipBehavior: Clip.antiAlias,
          child: InkWell(
            onTap: onTap,
            child: Padding(
              padding: EdgeInsets.all(AppSpace.md.w),
              child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Row(
                    crossAxisAlignment: CrossAxisAlignment.center,
                    children: [
                      tile,
                      SizedBox(width: AppSpace.md.w),
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(
                              title,
                              style: AppText.body(context).w600.colorExt(AppRole.textPrimary),
                            ),
                            SizedBox(height: 2.h),
                            Directionality(
                              textDirection: Directionality.of(context),
                              child: Text(
                                subtitle,
                                maxLines: 2,
                                overflow: TextOverflow.ellipsis,
                                style: AppText.caption(context).colorExt(AppRole.textSecondary),
                              ),
                            ),
                          ],
                        ),
                      ),
                    ],
                  ),
                  if (rowLabel != null && rowValue != null) ...[
                    SizedBox(height: 10.h),
                    Container(
                      padding: EdgeInsets.symmetric(horizontal: AppSpace.md.w, vertical: AppSpace.sm.h),
                      decoration: BoxDecoration(color: AppRole.surfaceSunken, borderRadius: AppRadius.md.radius),
                      child: Row(
                        children: [
                          Expanded(
                            child: Text(rowLabel!, style: AppText.caption(context).colorExt(AppRole.textSecondary)),
                          ),
                          Flexible(
                            child: Text(
                              rowValue!,
                              overflow: TextOverflow.ellipsis,
                              style: AppText.body(context).w600.colorExt(AppRole.textPrimary),
                            ),
                          ),
                        ],
                      ),
                    ),
                  ],
                  SizedBox(height: 10.h),
                  chip,
                  if (note != null) ...[
                    SizedBox(height: 4.h),
                    Text(note!, style: AppText.caption(context).colorExt(AppRole.textSecondary)),
                  ],
                  AnimatedSize(
                    duration: const Duration(milliseconds: 200),
                    alignment: Alignment.topCenter,
                    child: _hasActions
                        ? Padding(
                            padding: EdgeInsets.only(top: 10.h),
                            child: Row(
                              children: [
                                Expanded(
                                  child: AppButton(
                                    label: acceptLabel!,
                                    size: AppButtonSize.sm,
                                    isLoading: acceptLoading,
                                    onPressed: declineLoading ? null : onAccept,
                                  ),
                                ),
                                SizedBox(width: AppSpace.sm.w),
                                Expanded(
                                  child: AppButton(
                                    label: declineLabel!,
                                    size: AppButtonSize.sm,
                                    variant: AppButtonVariant.secondary,
                                    isLoading: declineLoading,
                                    onPressed: acceptLoading ? null : onDecline,
                                  ),
                                ),
                              ],
                            ),
                          )
                        : const SizedBox(width: double.infinity),
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}
