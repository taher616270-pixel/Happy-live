import 'package:general/src/features/profile/presentation/profile/view/widgets/unread_count_of.dart';
import 'package:general/src/features/profile/presentation/profile/view/components/counter_widget.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/user_data/user_data_bloc.dart';

class FFLFInfoBody extends StatelessWidget {
  const FFLFInfoBody({
    super.key,
    required this.onTap,
    required this.count,
    required this.title,
    required this.unreadKey,
    required this.isMyProfile,
    this.tappable = false,
    this.textColor,
    this.countFontSize = 14,
    this.titleFontSize = 14,
    this.titleWeight = FontWeight.w600,
  });
  final VoidCallback onTap;
  final bool isMyProfile;

  /// Opens on a tap although it is not the signed-in user's own counter (the people another person follows).
  final bool tappable;
  final String count, title;

  /// The key of this card under the server's `unread_counter`; null when the card has no badge.
  final String? unreadKey;
  final Color? textColor;
  final double countFontSize;
  final double titleFontSize;
  final FontWeight titleWeight;

  @override
  Widget build(BuildContext context) {
    final key = unreadKey;
    return InkWell(
      onTap: isMyProfile || tappable ? onTap : null,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.center,
        children: [
          BlocBuilder<FetchUserDataBloc, FetchUserDataState>(
            bloc: di<FetchUserDataBloc>(),
            buildWhen:
                (prev, curr) =>
                    prev.userEntity?.extras.raw('unread_counter') !=
                    curr.userEntity?.extras.raw('unread_counter'),
            builder: (context, state) {
              return CounterWidget(
                topPadding: -10.h,
                rightPadding: -17.w,
                padding: 4,
                fontSize: 10.sp,
                isMyProfile: isMyProfile,
                count:
                    key == null
                        ? '0'
                        : unreadCountOf(state.userEntity, key)?.toString() ?? '0',
                child: TextWidget(
                  count,
                  style: context.bodyMedium
                      .size(countFontSize)
                      .w600
                      .colorExt(
                        textColor != null
                            ? textColor ?? ColorManager.textPrimary
                            : ColorManager.textPrimary,
                      ),
                ),
              );
            },
          ),
          FittedBox(
            fit: BoxFit.scaleDown,
            child: TextWidget(
              title,
              style: context.bodyMedium
                  .size(titleFontSize)
                  .copyWith(
                    fontWeight: titleWeight,
                    color: textColor ?? ColorManager.secondaryText,
                  ),
            ),
          ),
        ],
      ),
    );
  }
}
