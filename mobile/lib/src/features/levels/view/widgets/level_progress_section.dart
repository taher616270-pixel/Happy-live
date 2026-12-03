import 'package:general/src/features/levels/exp_format.dart';
import 'package:general/src/features/levels/levels_strings.dart';
import 'package:general/src/features/levels/bloc/my_level/get_my_level_bloc.dart';
import 'package:general/src/features/levels/bloc/my_level/get_my_level_state.dart';

import 'package:general/src/core/index.dart';

class LevelProgressSection extends StatefulWidget {
  final Color levelTextColor;
  final Color progressBarColor;
  final Color progressBackgroundColor;
  final Color descriptionTextColor;
  final double progressBarHeight;
  final bool showDivider;
  final Color dividerColor;

  const LevelProgressSection({
    super.key,
    required this.levelTextColor,
    required this.progressBarColor,
    required this.progressBackgroundColor,
    required this.descriptionTextColor,
    required this.progressBarHeight,
    required this.showDivider,
    required this.dividerColor,
  });

  @override
  State<LevelProgressSection> createState() => _LevelProgressSectionState();
}

class _LevelProgressSectionState extends State<LevelProgressSection> {
  @override
  Widget build(BuildContext context) {
    return BlocBuilder<GetMyLevelBloc, GetMyLevelState>(
      bloc: di<GetMyLevelBloc>(),
      buildWhen: (prev, curr) => prev.myLevel != curr.myLevel,
      builder: (context, state) {
        final level = state.myLevel;
        double precentage = level?.senderPer ?? 0;
        num senderRemining = level?.senderRemining ?? 0;
        int nextSenderLevel = level?.nextSenderLevel ?? 0;
        final needText = LevelsStrings.needToUpgrade.tr(namedArgs: {'exp': formatExp(senderRemining), 'level': '$nextSenderLevel'});
        return Padding(
          padding: const EdgeInsets.symmetric(
            horizontal: 8.0,
          ),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                crossAxisAlignment: CrossAxisAlignment.center,
                children: [
                  TextWidget(
                    LevelsStrings.levelLabel.tr(namedArgs: {'level': '${level?.senderLevel ?? 0}'}),
                    isTranslate: false,
                    style: context.bodyMedium.copyWith(
                      color: widget.levelTextColor,
                      fontWeight: FontWeight.w600,
                    ),
                  ),
                  8.wBox,
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        AppProgress.linear(
                          value: precentage,
                          height: widget.progressBarHeight,
                          backgroundColor: widget.progressBackgroundColor,
                          color: widget.progressBarColor,
                        ),
                        4.hBox,
                        TextWidget(
                          needText,
                          style: AppText.micro(context, color: widget.descriptionTextColor),
                        ),
                      ],
                    ),
                  ),
                ],
              ),
              if (widget.showDivider) 15.hBox,
              if (widget.showDivider)
                AppDivider(
                  color: widget.dividerColor,
                ),
              15.hBox,
            ],
          ),
        );
      },
    );
  }
}
