import 'package:general/src/core/index.dart';
import 'package:general/src/features/agency/agency_strings.dart';

/// The join button pinned under the visitor's agency page: a bar of the card colour with round top corners and a light shadow, the button the
/// width of the screen less 32. After the request is sent it reads that it was, closed.
class AgencyJoinBar extends StatelessWidget {
  const AgencyJoinBar({super.key, required this.requested, required this.isLoading, required this.onJoin});

  final bool requested;
  final bool isLoading;
  final VoidCallback onJoin;

  @override
  Widget build(BuildContext context) {
    return DecoratedBox(
      decoration: BoxDecoration(
        color: AppRole.surface,
        borderRadius: BorderRadius.vertical(top: Radius.circular(20.r)),
        boxShadow: [BoxShadow(color: AppRole.border, blurRadius: 12, offset: const Offset(0, -2))],
      ),
      child: SafeArea(
        top: false,
        child: Padding(
          padding: EdgeInsets.fromLTRB(16.w, 12.h, 16.w, 12.h),
          child: AppButton(
            label: requested ? AgencyStrings.joinRequest : AgencyStrings.join,
            variant: requested ? AppButtonVariant.secondary : AppButtonVariant.primary,
            isLoading: isLoading,
            onPressed: requested ? null : onJoin,
          ),
        ),
      ),
    );
  }
}
